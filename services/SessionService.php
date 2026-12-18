<?php
namespace k7zz\humhub\bbb\services;

use k7zz\humhub\bbb\models\Session;
use k7zz\humhub\bbb\models\SessionMeeting;
use k7zz\humhub\bbb\models\SessionMeetingChat;
use k7zz\humhub\bbb\notifications\WebhookMissing;
use Yii;
use BigBlueButton\BigBlueButton;
use BigBlueButton\Core\InlinePresentation;
use BigBlueButton\Enum\HashingAlgorithm;
use BigBlueButton\Exceptions\NetworkException;
use BigBlueButton\Parameters\{
    CreateMeetingParameters,
    DeleteRecordingsParameters,
    EndMeetingParameters,
    GetMeetingInfoParameters,
    HooksCreateParameters,
    IsMeetingRunningParameters,
    JoinMeetingParameters,
    GetRecordingsParameters,
    PublishRecordingsParameters,
    SendChatMessageParameters,
    UpdateRecordingsParameters
};
use k7zz\humhub\bbb\models\RecordingFormat;
use k7zz\humhub\bbb\enums\Layouts;
use k7zz\humhub\bbb\Module;
use BigBlueButton\Enum\Role;
use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\modules\topic\models\Topic;
use yii\helpers\Url;
use humhub\libs\UUID;
use yii\httpclient\Client;

/**
 * Service class for handling BigBlueButton (BBB) session logic in HumHub.
 *
 * This service provides methods to:
 * - List, retrieve, and delete BBB sessions
 * - Start and join meetings
 * - Check if a meeting is running
 * - Manage and publish recordings
 *
 * The BBB server URL and secret are loaded from the module settings.
 */
class SessionService
{
    private const LIVE_RUNNING_CACHE_SECONDS = 15;
    private const LOCAL_RUNNING_VERIFY_SECONDS = 300;
    private const LIVE_INFO_CACHE_SECONDS = 20;
    // How long a meeting found lost in akka-apps is treated as not running
    // (unless it is started again or BBB reports a new meeting-started)
    private const LOST_MEETING_SECONDS = 3600;
    private const PROBE_USER_NAME = 'HumHub BBB health check';
    private const PROBE_TIMEOUT = 5;
    // Minimum time between two probes of the same meeting from the regular polling
    private const PROBE_INTERVAL = 60;
    // The probe user's credentials are reused as long as they work, so that not
    // every probe registers another (hidden) user in the meeting
    private const PROBE_CREDENTIALS_SECONDS = 43200;
    // userdata of the probe user, the BBB 4 probe looks for it (see probeUserMetadata())
    private const PROBE_USERDATA = 'humhubprobe';
    // BBB 4: akka-apps stores a registered user asynchronously, so a probe user that
    // isn't found right after the join is looked up once more after this delay
    private const PROBE_RECHECK_DELAY = 2;
    // Lock while queued chat messages are sent to BBB, see injectPendingMessages()
    private const CHAT_INJECT_LOCK_SECONDS = 60;
    private const CHAT_INJECT_RETRY_DELAY = 1;
    private const RECORDINGS_CACHE_SECONDS = 300;
    // After a failed recordings request, BBB isn't asked again for this long
    private const RECORDINGS_RETRY_SECONDS = 60;
    // Meeting IDs per getRecordings request, keeps the URL short
    private const RECORDINGS_BATCH_SIZE = 50;

    /**
     * @var BigBlueButton BBB API client instance
     */
    private BigBlueButton $bbb;

    /**
     * @var string Scheme and host of the BBB server, e.g. https://bbb.example.com
     */
    private string $serverRoot;

    /**
     * @var int Major version of the BBB server, see Module::getBbbVersion()
     */
    private int $bbbVersion;

    /**
     * Initializes the BBB API client using module settings.
     */
    public function __construct()
    {
        /* ---------- Settings laden ---------- */
        /** @var Module $module */
        $module = Yii::$app->getModule('bbb');
        $settings = $module->settings;
        $baseUrl = rtrim($settings->get('bbbUrl') ?? '', '/') . '/';
        $secret = $settings->get('bbbSecret') ?? '';

        $this->bbb = new BigBlueButton($baseUrl, $secret, null, HashingAlgorithm::SHA_256);
        $this->bbbVersion = $module->getBbbVersion();
        $parts = parse_url($baseUrl) ?: [];
        $this->serverRoot = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * Returns a query for sessions, optionally filtered by content container.
     * @param ContentContainerActiveRecord|null $container
     * @return \yii\db\ActiveQuery
     */
    private function getQueryStarter(?ContentContainerActiveRecord $container = null, bool $everyWhere = false)
    {
        if ($everyWhere) {
            return Session::find();
        }
        return Session::find()
            ->contentContainer($container);
    }

    /* ------------------------------------------------------------------ */
    /*  API-Methoden                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Returns all sessions of the whole instance: global ones and those of every space and profile.
     * @return Session[]
     */
    public function listEverywhere(): array
    {
        return $this->getQueryStarter(null, true)
            ->alias('session')
            ->joinWith('content')
            ->where(['session.deleted_at' => null])
            ->all();
    }

    /**
     * Returns when the last meeting of each given session ended.
     * Sessions without an ended meeting are left out.
     * @param int[] $sessionIds
     * @return array<int, int> session id => unix timestamp
     */
    public function getLastEndedAt(array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }

        $rows = SessionMeeting::find()
            ->select(['session_id', 'last_ended_at' => 'MAX(ended_at)'])
            ->where(['session_id' => $sessionIds])
            ->andWhere(['not', ['ended_at' => null]])
            ->groupBy('session_id')
            ->asArray()
            ->all();

        return array_map('intval', array_column($rows, 'last_ended_at', 'session_id'));
    }

    /**
     * Returns the topics of each given session.
     * @param Session[] $sessions
     * @return array<int, array<int, string>> session id => [topic id => topic name]
     */
    public function getTopics(array $sessions): array
    {
        $sessionIdByContent = [];
        foreach ($sessions as $session) {
            $sessionIdByContent[$session->content->id] = $session->id;
        }
        if ($sessionIdByContent === []) {
            return [];
        }

        // Raw rows: ActiveQuery would drop a topic's further sessions as duplicates of the join
        $rows = Topic::find()
            ->innerJoin('content_tag_relation', 'content_tag_relation.tag_id = content_tag.id')
            ->andWhere(['content_tag_relation.content_id' => array_keys($sessionIdByContent)])
            ->addSelect(['tagged_content_id' => 'content_tag_relation.content_id'])
            ->createCommand()
            ->queryAll();

        $topics = [];
        foreach ($rows as $row) {
            $topics[$sessionIdByContent[$row['tagged_content_id']]][(int) $row['id']] = $row['name'];
        }
        return $topics;
    }

    /**
     * Returns the recordings of the given sessions with their playback format types.
     *
     * Asks BBB for many meetings per request and caches the result per session, so that
     * listing sessions doesn't cost one BBB request per session. Sessions whose recordings
     * couldn't be fetched are left out.
     *
     * @param Session[] $sessions
     * @return array<int, array<string, string[]>> session id => [record id => format types]
     */
    public function getRecordingFormats(array $sessions): array
    {
        $result = [];
        $missing = [];
        foreach ($sessions as $session) {
            $cached = Yii::$app->cache->get($this->recordingsCacheKey($session));
            if (is_array($cached)) {
                $result[$session->id] = $cached;
            } elseif (!empty($session->uuid)) {
                $missing[$session->uuid] = $session;
            }
        }

        if ($missing === [] || Yii::$app->cache->get('bbb:recordings_unavailable')) {
            return $result;
        }

        foreach (array_chunk($missing, self::RECORDINGS_BATCH_SIZE, true) as $batch) {
            try {
                $params = new GetRecordingsParameters();
                // BBB accepts a comma separated list of meeting IDs
                $params->setMeetingID(implode(',', array_keys($batch)));
                $response = $this->bbb->getRecordings($params);
            } catch (\Throwable $e) {
                $response = null;
                Yii::warning('BBB-GetRecordings for the sessions overview failed: ' . self::errorText($e), 'bbb');
            }
            if (!$response || !$response->success()) {
                Yii::$app->cache->set('bbb:recordings_unavailable', true, self::RECORDINGS_RETRY_SECONDS);
                break;
            }

            $formats = array_fill_keys(array_keys($batch), []);
            foreach ($response->getRecords() as $record) {
                $uuid = $record->getMeetingId();
                if (isset($formats[$uuid])) {
                    $formats[$uuid][$record->getRecordId()] = array_map(
                        fn($format) => $format->getType(),
                        $record->getPlaybackFormats()
                    );
                }
            }
            foreach ($batch as $uuid => $session) {
                Yii::$app->cache->set($this->recordingsCacheKey($session), $formats[$uuid], self::RECORDINGS_CACHE_SECONDS);
                $result[$session->id] = $formats[$uuid];
            }
        }

        return $result;
    }

    /**
     * Drops the cached recordings of a session (see getRecordingFormats()),
     * e.g. when a recording got ready or was deleted.
     */
    public function clearRecordingsCache(Session $session): void
    {
        Yii::$app->cache->delete($this->recordingsCacheKey($session));
        Yii::$app->cache->delete('bbb:has_recordings:' . $session->id);
    }

    private function recordingsCacheKey(Session $session): string
    {
        return 'bbb:recording_formats:' . $session->id;
    }

    /**
     * Returns a list of all sessions, optionally filtered by content container and enabled status.
     * @param ContentContainerActiveRecord|null $container
     * @param bool $onlyEnabled
     * @return Session[]
     */
    public function list(ContentContainerActiveRecord $container = null, bool $onlyEnabled = false): array
    {
        $query = $this->getQueryStarter($container)
            ->alias('session')
            ->joinWith('content')
            ->where(['session.deleted_at' => null]);

        if ($onlyEnabled) {
            $query->andWhere(['session.enabled' => true]);
        }
        //Yii::error("Query: " . $query->createCommand()->getRawSql(), 'bbb');
        $result = $query->all();
        //Yii::error("Result: " . count($result), 'bbb');
        return $result;
    }

    /**
     * Retrieves a single session by ID, optionally filtered by content container.
     * @param int|null $id
     * @param ContentContainerActiveRecord|null $container
     * @return Session|null
     */
    public function get(?int $id = null, ContentContainerActiveRecord $container = null, bool $everyWhere = false): ?Session
    {
        if ($id === null) {
            return null;
        }

        $query = $this->getQueryStarter($container, $everyWhere)
            ->alias('session')
            ->joinWith('content')
            ->where(['session.id' => $id, 'session.deleted_at' => null]);

        return $query->one();
    }

    /**
     * Checks if a meeting with the given UUID is currently running.
     *
     * Answered from the local `bbb_session_meeting` table (kept up to date via the
     * BBB meeting-started/meeting-ended webhook) whenever possible, so that polling
     * from many clients doesn't translate into live BBB API calls. Only falls back
     * to asking BBB directly if the local state doesn't show a running meeting,
     * which could mean the webhook was never delivered; that fallback is throttled
     * per session so concurrent pollers collapse into a single BBB request.
     * @param string $uuid
     * @return bool
     */
    public function isRunning(string $uuid): bool
    {
        if (empty($uuid)) {
            Yii::error("UUID is empty, cannot check if meeting is running", 'bbb');
            return false; // UUID ist leer, also kann es nicht laufen
        }

        $session = Session::findOne(['uuid' => $uuid]);
        if ($session !== null && $this->isMarkedLost($session)) {
            return false;
        }
        if ($session !== null) {
            $hasOpenMeeting = SessionMeeting::find()
                ->where(['session_id' => $session->id, 'ended_at' => null])
                ->exists();
            if ($hasOpenMeeting) {
                $verifyKey = 'bbb_is_running_verified_' . $uuid;
                if (Yii::$app->cache->get($verifyKey) === true) {
                    return $this->confirmUsable($session);
                }

                $running = $this->requestRunningStatus($uuid, $session);
                if ($running === null) {
                    return true;
                }

                if ($running) {
                    Yii::$app->cache->set($verifyKey, true, self::LOCAL_RUNNING_VERIFY_SECONDS);
                    Yii::$app->cache->set('bbb_is_running_live_' . $uuid, ['running' => true], self::LIVE_RUNNING_CACHE_SECONDS);
                    return $this->confirmUsable($session);
                }

                $this->markNotRunning($session);
                return false;
            }
        }

        $cacheKey = 'bbb_is_running_live_' . $uuid;
        $cached = Yii::$app->cache->get($cacheKey);
        if (is_array($cached) && array_key_exists('running', $cached)) {
            $running = (bool) $cached['running'];
        } else {
            $running = $this->requestRunningStatus($uuid, $session);
            if ($running === null) {
                return false;
            }
            Yii::$app->cache->set($cacheKey, ['running' => $running], self::LIVE_RUNNING_CACHE_SECONDS);
        }

        return $running && ($session === null || $this->confirmUsable($session));
    }

    public function refreshRunningStatus(Session $session): bool
    {
        if (empty($session->uuid)) {
            return false;
        }

        $running = $this->requestRunningStatus($session->uuid, $session);
        if ($running === null) {
            return $this->isRunning($session->uuid);
        }

        if ($running && !$this->confirmUsable($session, force: true)) {
            return false;
        }

        Yii::$app->cache->set('bbb_is_running_live_' . $session->uuid, ['running' => $running], self::LIVE_RUNNING_CACHE_SECONDS);
        if ($running) {
            Yii::$app->cache->set('bbb_is_running_verified_' . $session->uuid, true, self::LOCAL_RUNNING_VERIFY_SECONDS);
        }
        if (!$running) {
            $this->markNotRunning($session);
        }

        return $running;
    }

    /**
     * Checks that a meeting bbb-web reports as running is really usable (see
     * probeMeetingUsable()) and handles it as ended if not. Called from the regular
     * polling too, so it is throttled per session and concurrent pollers don't pile up.
     * @param bool $force probe right now (e.g. right before joining)
     * @return bool false if the meeting turned out to be lost
     */
    private function confirmUsable(Session $session, bool $force = false): bool
    {
        $okKey = 'bbb_probe_ok_' . $session->uuid;
        $lockKey = 'bbb_probe_lock_' . $session->uuid;
        if (!$force) {
            if (Yii::$app->cache->get($okKey) !== false) {
                return true;
            }
            // Another request is probing already - keep the last known state meanwhile
            if (!Yii::$app->cache->add($lockKey, 1, self::PROBE_TIMEOUT * 3)) {
                return true;
            }
        }

        $usable = $this->probeMeetingUsable($session);
        if (!$force) {
            Yii::$app->cache->delete($lockKey);
        }
        if ($usable === false) {
            $this->handleLostMeeting($session);
            return false;
        }
        // Inconclusive results are throttled as well, BBB may just be slow or old
        Yii::$app->cache->set($okKey, time(), self::PROBE_INTERVAL);
        return true;
    }

    /**
     * bbb-web may keep reporting a meeting as running although akka-apps has lost it
     * (e.g. after an akka-apps restart or a lost "meeting ended" event). Joining then
     * fails inside the client ("Ooops...", akka-apps logs "Meeting not found").
     * Only the client's own session check reveals this, so a hidden probe user fetches
     * data the way the HTML5 client does (see probeSession()).
     * @return bool|null true = usable, false = lost in akka-apps, null = inconclusive
     *                   (e.g. BBB < 3.0 without that endpoint, network problems)
     */
    private function probeMeetingUsable(Session $session): ?bool
    {
        $credentialsKey = 'bbb_probe_credentials_' . $session->uuid;
        $credentials = Yii::$app->cache->get($credentialsKey);
        if (is_array($credentials)) {
            if ($this->probeSession($session, $credentials) === true) {
                return true;
            }
            // The credentials may just be stale (e.g. from an earlier meeting),
            // so only a fresh probe join is conclusive
            Yii::$app->cache->delete($credentialsKey);
        }

        $credentials = $this->probeJoin($session);
        if ($credentials === null) {
            return null;
        }
        $usable = $this->probeSession($session, $credentials);
        if ($usable === false && $this->bbbVersion >= Module::BBB_VERSION_4) {
            // A false result ends the meeting, so make sure akka-apps wasn't just slow
            // to store the probe user
            sleep(self::PROBE_RECHECK_DELAY);
            $usable = $this->probeSession($session, $credentials);
        }
        if ($usable === true) {
            Yii::$app->cache->set($credentialsKey, $credentials, self::PROBE_CREDENTIALS_SECONDS);
        }
        return $usable;
    }

    /**
     * Registers the hidden probe user (as moderator, to skip the guest lobby).
     * @return array{token:string,cookie:string}|null
     */
    private function probeJoin(Session $session): ?array
    {
        try {
            $jp = (new JoinMeetingParameters($session->uuid, self::PROBE_USER_NAME, Role::MODERATOR))
                ->setUserID('humhub-probe')
                ->setRedirect(false)
                ->setExcludeFromDashboard(true)
                ->addUserData(self::PROBE_USERDATA, '1');
            $join = (new Client())->get($this->bbb->getJoinMeetingURL($jp), null, [], ['timeout' => self::PROBE_TIMEOUT])->send();
            $xml = $join->isOk ? @simplexml_load_string($join->content) : false;
            $token = $xml ? (string) $xml->session_token : '';
            if ($token === '') {
                return null;
            }
            // The session check needs the JSESSIONID cookie of the join as well
            $cookies = [];
            foreach ($join->cookies as $cookie) {
                $cookies[] = $cookie->name . '=' . $cookie->value;
            }
            return ['token' => $token, 'cookie' => implode('; ', $cookies)];
        } catch (\Throwable $e) {
            Yii::warning("BBB probe join failed for session {$session->name} ({$session->id}): " . self::errorText($e), 'bbb');
            return null;
        }
    }

    /**
     * Checks the probe user's session the way the HTML5 client of the configured
     * BBB version does.
     * @param array{token:string,cookie:string} $credentials
     * @return bool|null see probeMeetingUsable()
     */
    private function probeSession(Session $session, array $credentials): ?bool
    {
        return $this->bbbVersion >= Module::BBB_VERSION_4
            ? $this->probeUserMetadata($session, $credentials)
            : $this->probeClientSettings($session, $credentials);
    }

    /**
     * BBB 3: fetches the client settings.
     * @param array{token:string,cookie:string} $credentials
     * @return bool|null see probeMeetingUsable()
     */
    private function probeClientSettings(Session $session, array $credentials): ?bool
    {
        try {
            $response = (new Client())->get(
                $this->serverRoot . '/api/rest/clientSettings',
                null,
                ['x-session-token' => $credentials['token'], 'Cookie' => $credentials['cookie']],
                ['timeout' => self::PROBE_TIMEOUT]
            )->send();
            if ($response->isOk && str_contains($response->content, 'meeting_clientSettings')) {
                return true;
            }
            // The auth hook got no user back from akka-apps
            if (str_contains($response->content, 'x-hasura-role')) {
                return false;
            }
            return null;
        } catch (\Throwable $e) {
            Yii::warning("BBB probe failed for session {$session->name} ({$session->id}): " . self::errorText($e), 'bbb');
            return null;
        }
    }

    /**
     * BBB 4 removed /api/rest/clientSettings, so the probe user's own metadata is
     * fetched instead. bbb-web checks the session first (session token plus JSESSIONID
     * cookie of the join, else HTTP 401); the metadata then comes from the users
     * akka-apps keeps, so the probe user's userdata only shows up if akka-apps
     * knows the meeting.
     * @param array{token:string,cookie:string} $credentials
     * @return bool|null see probeMeetingUsable()
     */
    private function probeUserMetadata(Session $session, array $credentials): ?bool
    {
        try {
            $response = (new Client())->get(
                $this->serverRoot . '/api/rest/userMetadata',
                null,
                ['x-session-token' => $credentials['token'], 'Cookie' => $credentials['cookie']],
                ['timeout' => self::PROBE_TIMEOUT]
            )->send();
            // The auth hook got no user back from akka-apps
            if (str_contains($response->content, 'x-hasura-role')) {
                return false;
            }
            $data = $response->isOk ? json_decode($response->content, true) : null;
            if (!is_array($data['user_metadata'] ?? null)) {
                // e.g. 401: bbb-web doesn't accept the session (anymore)
                return null;
            }
            foreach ($data['user_metadata'] as $entry) {
                if (($entry['parameter'] ?? null) === self::PROBE_USERDATA) {
                    return true;
                }
            }
            // bbb-web accepted the session, but akka-apps doesn't know the probe user
            return false;
        } catch (\Throwable $e) {
            Yii::warning("BBB probe failed for session {$session->name} ({$session->id}): " . self::errorText($e), 'bbb');
            return null;
        }
    }

    private function isMarkedLost(Session $session): bool
    {
        return Yii::$app->cache->get('bbb_meeting_lost_' . $session->uuid) !== false;
    }

    /**
     * Clears the "lost meeting" marker, e.g. when a new meeting was started.
     */
    public function clearLostMarker(Session $session): void
    {
        Yii::$app->cache->delete('bbb_meeting_lost_' . $session->uuid);
    }

    /**
     * Treats a meeting lost in akka-apps as ended and asks BBB to end it, so that
     * bbb-web forgets it and the session can be started again.
     */
    private function handleLostMeeting(Session $session): void
    {
        Yii::error("BBB meeting of session {$session->name} ({$session->id}) is reported running by bbb-web but unknown to akka-apps - treating it as ended", 'bbb');
        Yii::$app->cache->set('bbb_meeting_lost_' . $session->uuid, time(), self::LOST_MEETING_SECONDS);
        Yii::$app->cache->delete('bbb_probe_ok_' . $session->uuid);
        Yii::$app->cache->delete('bbb_probe_credentials_' . $session->uuid);
        $this->markNotRunning($session);
        try {
            $this->bbb->endMeeting(new EndMeetingParameters($session->uuid));
        } catch (\Throwable $e) {
            Yii::warning("BBB-EndMeeting for lost meeting of session {$session->name} ({$session->id}) failed: " . self::errorText($e), 'bbb');
        }
    }

    /**
     * Error text for the log. The library reports every HTTP status outside 2xx as
     * NetworkException "Bad response." with the status as code: add it, so that e.g.
     * a 503 of a proxy in front of BBB can be told apart from a 401 or 404.
     */
    private static function errorText(\Throwable $e): string
    {
        if ($e instanceof NetworkException && $e->getCode() > 0) {
            return "HTTP {$e->getCode()}: {$e->getMessage()}";
        }
        return $e->getMessage();
    }

    private function requestRunningStatus(string $uuid, ?Session $session = null): ?bool
    {
        try {
            return $this->bbb
                ->isMeetingRunning(new IsMeetingRunningParameters($uuid))
                ->isRunning();
        } catch (\Throwable $e) {
            $label = $session ? "{$session->name} ({$session->id})" : $uuid;
            Yii::warning("BBB-IsMeetingRunning failed for session {$label}: " . self::errorText($e), 'bbb');
            return null;
        }
    }

    /**
     * Returns live statistics of a running meeting (participants, audio, video, recording, start time).
     *
     * Fetched via getMeetingInfo and cached per session, so that many polling clients
     * collapse into one BBB request per cache period. Returns null if the meeting isn't
     * running or BBB can't be reached.
     * @return array{participants:int,moderators:int,video:int,recording:bool,startTime:int}|null
     */
    public function getLiveInfo(Session $session): ?array
    {
        if (empty($session->uuid)) {
            return null;
        }

        $info = Yii::$app->cache->getOrSet(
            'bbb_live_info_' . $session->uuid,
            function () use ($session) {
                try {
                    $response = $this->bbb->getMeetingInfo(new GetMeetingInfoParameters($session->uuid));
                    if (!$response->success()) {
                        return null;
                    }
                    $meeting = $response->getMeeting();
                    if (!$meeting->isRunning()) {
                        return null;
                    }
                    return [
                        'participants' => $meeting->getParticipantCount(),
                        'moderators' => $meeting->getModeratorCount(),
                        'video' => $meeting->getVideoCount(),
                        'startTime' => (int) floor($meeting->getStartTime() / 1000),
                    ];
                } catch (\Throwable $e) {
                    Yii::warning("BBB-GetMeetingInfo failed for session {$session->name} ({$session->id}): " . self::errorText($e), 'bbb');
                    return null;
                }
            },
            self::LIVE_INFO_CACHE_SECONDS
        );
        if ($info === null) {
            return null;
        }

        // BBB's <recording> only says the meeting *may* be recorded, not that it currently is.
        // The actual state is only known from the recording-started/-stopped webhooks.
        $info['recording'] = $this->isRecordingActive($session);
        return $info;
    }

    private function isRecordingActive(Session $session): bool
    {
        $last = SessionMeetingChat::find()
            ->alias('c')
            ->innerJoin(SessionMeeting::tableName() . ' m', 'm.id = c.session_meeting_id')
            ->where([
                'm.session_id' => $session->id,
                'm.ended_at' => null,
                'c.source' => SessionMeetingChat::SOURCE_SYSTEM,
                'c.message' => ['recording-started', 'recording-stopped'],
            ])
            ->orderBy(['c.id' => SORT_DESC])
            ->select('c.message')
            ->scalar();
        return $last === 'recording-started';
    }

    public function markNotRunning(Session $session, ?int $endedAt = null): int
    {
        $endedAt ??= time();
        $count = SessionMeeting::updateAll(
            ['ended_at' => $endedAt],
            ['session_id' => $session->id, 'ended_at' => null]
        );

        Yii::$app->cache->set('bbb_is_running_live_' . $session->uuid, ['running' => false], self::LIVE_RUNNING_CACHE_SECONDS);
        Yii::$app->cache->delete('bbb_is_running_verified_' . $session->uuid);

        if ($count > 0) {
            (new SessionMeetingChat([
                'session_id' => $session->id,
                'session_meeting_id' => null,
                'source' => SessionMeetingChat::SOURCE_SYSTEM,
                'message' => 'meeting-ended',
                'sender_name' => '',
                'created_at' => $endedAt,
            ]))->save();
        }

        return $count;
    }

    /**
     * Sends the queued HumHub chat messages of a session into its BBB meeting.
     *
     * HumHub messages are queued (session_meeting_id and sent_at null) until BBB took
     * them. bbb-web only accepts sendChatMessage once a user is in the meeting
     * ("meetingNotFound" before, also right after createMeeting), so this runs when a
     * user joined (webhook) and whenever a message is written during a meeting.
     * Messages BBB rejects for good (e.g. longer than 500 characters) are assigned to
     * the meeting unsent and stay HumHub-only.
     * @return int number of messages sent
     */
    public function injectPendingMessages(Session $session, SessionMeeting $meeting): int
    {
        // Concurrent triggers (several joins, messages written meanwhile) must not send twice
        $lockKey = 'bbb_chat_inject_' . $session->id;
        if (!Yii::$app->cache->add($lockKey, 1, self::CHAT_INJECT_LOCK_SECONDS)) {
            return 0;
        }

        $sent = 0;
        $retried = false;
        try {
            // Messages written while injecting are picked up by the next round
            while ($pending = SessionMeetingChat::findPendingForSession($session->id)->all()) {
                foreach ($pending as $chat) {
                    $result = $this->injectChat($session, $meeting, $chat);
                    if ($result === 'notRunning' && $sent === 0 && !$retried) {
                        // The user-joined webhook may arrive before bbb-web registered the join
                        $retried = true;
                        sleep(self::CHAT_INJECT_RETRY_DELAY);
                        $result = $this->injectChat($session, $meeting, $chat);
                    }
                    if ($result === 'notRunning') {
                        return $sent;
                    }
                    if ($result === 'sent') {
                        $sent++;
                    }
                }
            }
            return $sent;
        } finally {
            Yii::$app->cache->delete($lockKey);
        }
    }

    /**
     * @return string 'sent', 'notRunning' (still queued) or 'rejected' (stays HumHub-only)
     */
    private function injectChat(Session $session, SessionMeeting $meeting, SessionMeetingChat $chat): string
    {
        // Marked as sent beforehand: BBB echoes the message back via webhook, possibly
        // before sendChatMessage returns, and the echo check needs meeting and sent_at
        $chat->session_meeting_id = $meeting->id;
        $chat->sent_at = time();
        $chat->save(false);

        try {
            $response = $this->bbb->getSendChatMessage(new SendChatMessageParameters(
                $session->uuid,
                $chat->message,
                $chat->sender_name . SessionMeetingChat::BBB_MSG_SUFFIX
            ));
        } catch (\Throwable $e) {
            Yii::warning("BBB-SendChatMessage failed for session {$session->name} ({$session->id}), message kept queued: " . self::errorText($e), 'bbb');
            $response = null;
        }

        if ($response !== null && $response->success()) {
            return 'sent';
        }
        if ($response === null || $response->getMessageKey() === 'meetingNotFound') {
            // Nobody in the meeting (yet) or BBB unreachable: back into the queue
            $chat->session_meeting_id = null;
            $chat->sent_at = null;
            $chat->save(false);
            return 'notRunning';
        }

        $chat->sent_at = null;
        $chat->save(false);
        Yii::error("BBB rejected chat message {$chat->id} of session {$session->name} ({$session->id}), it stays in HumHub only: "
            . $response->getMessageKey() . ' ' . $response->getMessage(), 'bbb');
        return 'rejected';
    }

    /**
     * Starts a new BBB session (idempotent) and returns the moderator join URL.
     * @param Session $s
     * @param ContentContainerActiveRecord|null $container
     * @return string Moderator join URL
     */
    public function start(Session $s, ContentContainerActiveRecord $container = null): string|null
    {
        $exitUrl = $container ? $container->createUrl('/bbb/session/exit') :
            Url::to('/bbb/session/exit');
        $anonymousJoinUrl = Url::to('/bbb/public/join/' . $s->public_token, true);
        $description = $s->description ?? '';
        if ($s->public_token && $s->public_join) {
            $description .= "\n\n<br><br>" . Yii::t('BbbModule.base', 'Public join link for this session: <a href="{link}">{link}</a>', [
                'link' => $anonymousJoinUrl
            ]);
        }
        $moderatorInfo = Yii::t(
            'BbbModule.base',
            'You are the moderator of this session. As such, you have additional permissions and responsibilities compared to regular participants.'
            . ' Moderators can not be randomly assigned to breakout rooms!'
        );

        $moderatorInfo .= ($s->has_waitingroom ?
            Yii::t('BbbModule.base', ' Participants will be placed in the waiting room until a moderator accepts them.') :
            Yii::t('BbbModule.base', ' Participants will enter directly.'));

        $p = (new CreateMeetingParameters($s->uuid, $s->title))
            ->setRecord((bool) $s->allow_recording)
            ->setAllowStartStopRecording((bool) $s->allow_recording)
            ->setWelcome($description)
            ->setMuteOnStart((bool) $s->mute_on_entry)
            ->setAllowModsToUnmuteUsers(true)
            ->setAllowModsToEjectCameras(true)
            ->setAllowPromoteGuestToModerator(true)
            ->setBreakout(false)
            ->setMeetingKeepEvents(true)
            ->setGuestPolicy(
                $s->has_waitingroom ? "ASK_MODERATOR" : "ALWAYS_ACCEPT"
            )
            ->setModeratorOnlyMessage($moderatorInfo)
            ->setLogoutURL(Yii::$app->urlManager->createAbsoluteUrl($exitUrl . "?highlight=" . $s->id))
            // BBB 4 ignores the layouts of BBB 3 and vice versa
            ->setMeetingLayout(Layouts::normalize($s->layout, $this->bbbVersion));

        if ($s->presentation_file_id > 0) {
            $presentationFile = $s->getPresentationFile();
            if ($presentationFile === null || !$presentationFile->store->has()) {
                throw new \RuntimeException("BBB presentation file for session {$s->id} is missing.");
            }

            $p->addPresentation(new InlinePresentation($presentationFile->store->getContent(), $s->name . "_presentation.pdf"));
        }

        // createMeeting on a meeting that bbb-web still keeps (although lost in akka-apps)
        // would just return that broken meeting again
        if ($this->isMarkedLost($s)) {
            if ($this->requestRunningStatus($s->uuid, $s)) {
                Yii::error("BBB: cannot start session {$s->name} ({$s->id}) - bbb-web still keeps the lost meeting, restarting bbb-web on the BBB server is required", 'bbb');
                return null;
            }
            $this->clearLostMarker($s);
        }

        // Register webhook before createMeeting so meeting-started fires into an already-registered hook
        $hookRegistered = $this->registerMeetingWebhook($s);

        if (!$hookRegistered) {
            // Surface the problem right inside BBB: moderatorOnlyMessage is shown
            // in the chat to every (also later joining) moderator, never to participants.
            // Only effective when this createMeeting actually creates the meeting —
            // BBB ignores all params when the meeting is already running.
            Yii::warning("BBB: appending webhook-failure warning to moderatorOnlyMessage for session {$s->name} ({$s->id})", 'bbb');
            $p->setModeratorOnlyMessage(
                $moderatorInfo . "\n\n<br><br><b>⚠️ " . Yii::t(
                    'BbbModule.base',
                    'Warning: Webhook registration with the BBB server failed. Chat integration and meeting status tracking in HumHub will not work for this meeting. Please check the bbb-webhooks service.'
                ) . '</b>'
            );
        }

        try {
            $r = $this->bbb->createMeeting($p);
        } catch (NetworkException $e) {
            Yii::error("BBB-CreateMeeting network failure for session {$s->name} ({$s->id}): " . self::errorText($e), 'bbb');
            return null;
        }
        if (!$r->success()) {
            Yii::error("BBB-CreateMeeting failed for session {$s->name} ({$s->id}): " . $r->getMessage(), 'bbb');
            return null;
        }

        if (!$hookRegistered) {
            WebhookMissing::notifyModerators($s);
            // Flag for the session page poller so moderators get an inline banner
            // without waiting for the (slow) live-poll notification delivery
            Yii::$app->cache->set('bbb:hook_failed:' . $s->id, time(), 600);
        }

        return $this->joinUrl($s, true);
    }

    /**
     * Builds a join URL for the current user for the given session.
     * @param Session $session
     * @param bool $moderator
     * @return string
     */
    public function joinUrl(Session $session, bool $moderator = false): string
    {
        $jp = (new JoinMeetingParameters(
            $session->uuid,
            Yii::$app->user->identity->displayName,
            $moderator ? Role::MODERATOR : Role::VIEWER
        ))
            ->setUserID((string) Yii::$app->user->identity->id);
        $jp->setAvatarURL(Url::to(Yii::$app->user->identity->getImage()->getUrl(), true));
        if ($session->camera_bg_image_file_id > 0) {
            $cameraBgImageUrl = Url::to('/bbb/public/download', true)
                . "?id=" . $session->id
                . "&type=camera-bg-image&inline=true&embeddable=true";
            $jp->setWebcamBackgroundURL($cameraBgImageUrl);
        }

        if ($session->start_participants_minimized) {
            $jp->addUserData('bbb_show_participants_on_login', false);
        } elseif ($session->start_chat_minimized) {
            $jp->addUserData('bbb_show_public_chat_on_login', false);
        }
        if ($session->start_presentation_hidden) {
            $jp->addUserData('bbb_hide_presentation_on_join', true);
        }

        return $this->bbb->getJoinMeetingURL($jp);
    }

    /**
     * Registers the BBB meeting-lifecycle webhook for the given session's meeting.
     *
     * Always registered (independent of the BBB-chat setting) because
     * meeting-started/meeting-ended events are also how isRunning() tracks state
     * locally without hitting the BBB API on every poll. Chat events still arrive
     * for sessions with chat integration off, but are simply never surfaced since
     * the chat UI isn't rendered for them.
     */
    private function registerMeetingWebhook(Session $session): bool
    {
        $callbackUrl = Yii::$app->urlManager->createAbsoluteUrl(['/bbb/webhook/receive']);
        Yii::warning("BBB-HooksCreate: registering hook for session {$session->name} ({$session->id}) → {$callbackUrl}", 'bbb');

        $hp = (new HooksCreateParameters($callbackUrl))
            ->setMeetingID($session->uuid);

        try {
            $result = $this->bbb->hooksCreate($hp);
            if (!$result->success()) {
                Yii::error("BBB-HooksCreate failed for session {$session->name} ({$session->id}): " . $result->getMessage(), 'bbb');
                return false;
            }
            Yii::warning("BBB-HooksCreate: hook registered successfully (hookId=" . $result->getHookId() . ")", 'bbb');
            return true;
        } catch (\Throwable $e) {
            Yii::warning("BBB-HooksCreate failed for session {$session->name} ({$session->id}): " . self::errorText($e), 'bbb');
            return false;
        }
    }

    public function anonymousJoinUrl(Session $session, string $displayName): string
    {
        $jp = (new JoinMeetingParameters($session->uuid, $displayName, Role::VIEWER))
            ->setUserID(UUID::v4());
        return $this->bbb->getJoinMeetingURL($jp);
    }

    /**
     * Retrieves recordings for a session.
     * Admins see all recordings, members only published ones.
     * @param int|null $id
     * @param ContentContainerActiveRecord|null $container
     * @return array
     */
    public function hasRecordings(Session $session): bool
    {
        return (bool) Yii::$app->cache->getOrSet(
            'bbb:has_recordings:' . $session->id,
            function () use ($session) {
                try {
                    $params = new GetRecordingsParameters();
                    $params->setMeetingID($session->uuid);
                    $response = $this->bbb->getRecordings($params);
                    return $response && $response->success() && count($response->getRecords()) > 0;
                } catch (\Exception $e) {
                    return false;
                }
            },
            60
        );
    }

    public function getRecordings(?int $id = null, ?ContentContainerActiveRecord $container = null): array
    {
        $session = $this->get($id, $container);
        if (!$session) {
            return [];
        }

        $params = new GetRecordingsParameters();
        $params->setMeetingID($session->uuid);
        try {
            $response = $this->bbb->getRecordings($params);
            if ($response && $response->success()) {
                return $response->getRecords();
            }
        } catch (\Exception $e) {
            Yii::error("BBB-GetRecordings failed for session {$session->name}: " . self::errorText($e), 'bbb');
        }
        return [];
    }

    /**
     * Soft-deletes a session by setting its deleted_at timestamp.
     * @param int|null $id
     * @param ContentContainerActiveRecord|null $container
     * @return bool|null
     */
    public function delete(?int $id = null, ContentContainerActiveRecord $container = null): ?bool
    {
        if ($id === null) {
            return null;
        }

        $query = $this->getQueryStarter($container)
            ->alias('session')
            ->joinWith('content')
            ->where(['session.id' => $id, 'session.deleted_at' => null]);

        $session = $query->one();
        if ($session) {
            $session->deleted_at = time();
            return $session->save();
        }
        return false;
    }

    /**
     * Publishes or unpublishes a single format of a BBB recording.
     * Visibility is tracked in our own DB (bbb_recording_format).
     * @param string $recordId   BBB record ID
     * @param string $formatType e.g. 'presentation', 'video'
     * @param bool   $publish
     * @return bool
     */
    public function publishRecordingFormat(string $recordId, string $formatType, bool $publish): bool
    {
        return RecordingFormat::setPublished($recordId, $formatType, $publish);
    }

    /**
     * Permanently deletes a BBB recording for the given session.
     * Also removes local per-format visibility rows for the deleted recording.
     * @param Session $session
     * @param string $recordId
     * @return bool
     */
    public function deleteRecording(Session $session, string $recordId): bool
    {
        try {
            $recordingsParams = new GetRecordingsParameters();
            $recordingsParams->setMeetingID($session->uuid);
            $recordingsResponse = $this->bbb->getRecordings($recordingsParams);

            if (!$recordingsResponse || !$recordingsResponse->success()) {
                Yii::warning("BBB-DeleteRecordings pre-check failed for session {$session->name}: cannot load recordings list", 'bbb');
                return false;
            }

            $belongsToSession = false;
            foreach ($recordingsResponse->getRecords() as $record) {
                if ($record->getRecordId() === $recordId) {
                    $belongsToSession = true;
                    break;
                }
            }

            if (!$belongsToSession) {
                Yii::warning("BBB-DeleteRecordings denied: record {$recordId} does not belong to session {$session->name} ({$session->id})", 'bbb');
                return false;
            }

            $params = new DeleteRecordingsParameters($recordId);
            $response = $this->bbb->deleteRecordings($params);
            $deleted = $response && $response->success() && $response->isDeleted();

            if ($deleted) {
                RecordingFormat::deleteAll(['record_id' => $recordId]);
                $this->clearRecordingsCache($session);
            }

            return $deleted;
        } catch (\Throwable $e) {
            Yii::error("BBB-DeleteRecordings failed for record {$recordId}: " . self::errorText($e), 'bbb');
            return false;
        }
    }

}
