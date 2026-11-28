<?php

namespace k7zz\humhub\bbb\controllers;

use humhub\modules\content\widgets\richtext\RichText;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use k7zz\humhub\bbb\controllers\BaseContentController;
use k7zz\humhub\bbb\models\RecordingFormat;
use k7zz\humhub\bbb\models\Session;
use k7zz\humhub\bbb\models\SessionsFilter;
use Yii;

/**
 * Controller for listing BBB sessions, globally or in a content container (space or user).
 *
 * Shows only sessions the user can see and join or start.
 */
class SessionsController extends BaseContentController
{
    /**
     * Lists the sessions of the current content container, or globally.
     *
     * Globally, the "container" filter switches between global sessions (default, or all
     * sessions if there are no global ones), all sessions and those of a single space or
     * profile. Everywhere, the list can be narrowed down by search, topic, status and
     * toggles (see SessionsFilter).
     *
     * Filters are only offered where they make a difference: a filter that would keep
     * all or none of the listed sessions is hidden unless it is active.
     *
     * @param int|null $highlight ID to highlight in the view
     * @return string
     */
    public function actionIndex(?int $highlight = 0)
    {
        $filter = SessionsFilter::fromQueryParams(Yii::$app->request->get());

        $canAccess = fn(Session $s) => $this->isVisible($s) && ($s->canJoin() || $s->canStart());

        $containerFilter = null;

        if ($this->contentContainer) {
            $filter->container = SessionsFilter::CONTAINER_GLOBAL;
            $groups = [[
                'container' => $this->contentContainer,
                'sessions' => array_values(array_filter($this->svc->list($this->contentContainer), $canAccess)),
            ]];
        } else {
            $global = [];
            $byContainer = [];
            foreach (array_filter($this->svc->listEverywhere(), $canAccess) as $session) {
                $container = $session->content->container;
                if ($container === null) {
                    $global[] = $session;
                    continue;
                }
                $byContainer[$container->guid] ??= ['container' => $container, 'sessions' => []];
                $byContainer[$container->guid]['sessions'][] = $session;
            }

            $spaceGroups = array_filter($byContainer, fn($g) => $g['container'] instanceof Space);
            $userGroups = array_diff_key($byContainer, $spaceGroups);
            $byName = fn($a, $b) => strnatcasecmp($a['container']->displayName, $b['container']->displayName);
            uasort($spaceGroups, $byName);
            uasort($userGroups, $byName);

            // The dropdown only makes sense with at least two places that have sessions
            if (($global !== [] ? 1 : 0) + count($byContainer) > 1) {
                $containerFilter = [
                    'global' => $global !== [],
                    'spaces' => array_map(fn($g) => $g['container'], $spaceGroups),
                    'users' => array_map(fn($g) => $g['container'], $userGroups),
                ];
            }

            $globalGroup = ['container' => null, 'sessions' => $global];
            if (isset($byContainer[$filter->container])) {
                $groups = [$byContainer[$filter->container]];
            } elseif ($filter->container === SessionsFilter::CONTAINER_ALL || $global === []) {
                // Without global sessions, the sessions of spaces and profiles are the better default
                $filter->container = SessionsFilter::CONTAINER_ALL;
                $groups = array_merge([$globalGroup], array_values($spaceGroups), array_values($userGroups));
            } else {
                // Global, or an unknown, inaccessible or no longer existing container
                $filter->container = SessionsFilter::CONTAINER_GLOBAL;
                $groups = [$globalGroup];
            }
        }

        $sessions = array_merge(...array_column($groups, 'sessions'));
        $lastEndedAt = $this->svc->getLastEndedAt(array_map(fn($s) => $s->id, $sessions));
        $topics = $this->svc->getTopics($sessions);
        // Costs a BBB request, so skip it where no filter is offered anyway
        $recorded = count($sessions) > 1 ? $this->getSessionIdsWithVisibleRecordings($sessions) : [];
        $recentSince = time() - SessionsFilter::RECENTLY_ENDED_DAYS * 86400;
        $userId = Yii::$app->user->isGuest ? null : (int) Yii::$app->user->id;

        foreach ($groups as $i => $group) {
            $groups[$i]['rows'] = array_map(function (Session $s) use ($lastEndedAt, $topics, $recorded, $recentSince, $userId) {
                $running = $this->svc->isRunning($s->uuid);
                $endedAt = $lastEndedAt[$s->id] ?? null;
                $sessionTopics = $topics[$s->id] ?? [];
                return [
                    'model' => $s,
                    'running' => $running,
                    'lastEndedAt' => $endedAt,
                    'recentlyEnded' => !$running && $endedAt !== null && $endedAt >= $recentSince,
                    'moderated' => $userId !== null && $s->isModerator(),
                    'created' => $userId !== null && (int) $s->content->created_by === $userId,
                    'recorded' => isset($recorded[$s->id]),
                    'topicIds' => array_keys($sessionTopics),
                    'searchText' => implode(' ', [
                        $s->title,
                        RichText::convert($s->description),
                        implode(' ', $sessionTopics),
                        $s->content->container->displayName ?? '',
                    ]),
                ];
            }, $group['sessions']);
            unset($groups[$i]['sessions']);
        }

        $allRows = array_merge(...array_column($groups, 'rows'));
        $totalCount = count($allRows);
        $countMatches = fn(SessionsFilter $f) => count(array_filter($allRows, [$f, 'matches']));
        $unfiltered = $filter->reset();
        // A filter splits the list if it would keep some, but not all of the unfiltered sessions
        $splits = function (array $changes) use ($countMatches, $unfiltered, $totalCount): bool {
            $count = $countMatches($unfiltered->with($changes));
            return $count > 0 && $count < $totalCount;
        };

        $topicNames = array_replace([], ...array_values($topics));
        natcasesort($topicNames);
        if ($filter->topic !== null && !isset($topicNames[$filter->topic])) {
            // Topic no longer assigned to any of the listed sessions
            $filter->topic = null;
        }
        $topicOptions = [];
        foreach ($topicNames as $id => $name) {
            if ($filter->topic === $id || $splits(['topic' => $id])) {
                $topicOptions[$id] = ['name' => $name, 'count' => $countMatches($filter->with(['topic' => $id]))];
            }
        }

        // Filter buttons: "on" changes, and "off" changes to switch an active one off again
        $buttons = [
            'running' => [['status' => SessionsFilter::STATUS_RUNNING], ['status' => '']],
            'ended' => [['status' => SessionsFilter::STATUS_ENDED], ['status' => '']],
        ];
        foreach (SessionsFilter::TOGGLES as $toggle) {
            $buttons[$toggle] = [[$toggle => true], [$toggle => false]];
        }
        $filterButtons = [];
        foreach ($buttons as $key => [$on, $off]) {
            $active = $filter->with($on)->toQueryParams() === $filter->toQueryParams();
            if ($active || $splits($on)) {
                $filterButtons[$key] = [
                    'active' => $active,
                    'count' => $countMatches($filter->with($on)),
                    'toggled' => $filter->with($active ? $off : $on),
                ];
            }
        }

        foreach ($groups as $i => $group) {
            $rows = array_values(array_filter($group['rows'], [$filter, 'matches']));
            if ($filter->status === SessionsFilter::STATUS_ENDED) {
                usort($rows, fn($a, $b) => $b['lastEndedAt'] <=> $a['lastEndedAt']);
            }
            $groups[$i]['rows'] = $rows;
        }

        // Section headers only if they tell more than "global sessions"
        $nonEmpty = array_values(array_filter($groups, fn($g) => $g['rows'] !== []));
        $grouped = $filter->container === SessionsFilter::CONTAINER_ALL
            && (count($nonEmpty) > 1 || ($nonEmpty[0]['container'] ?? null) !== null);

        return $this->render('@bbb/views/sessions/index', [
            'filter' => $filter,
            'groups' => $groups,
            'grouped' => $grouped,
            'totalCount' => $totalCount,
            'containerFilter' => $containerFilter,
            'showSearch' => $filter->q !== '' || $totalCount > SessionsFilter::SEARCH_MIN_SESSIONS,
            'topicOptions' => $topicOptions,
            'filterButtons' => $filterButtons,
            'highlightId' => $highlight,
        ]);
    }

    /**
     * Returns the IDs of the sessions that have recordings the current user can see:
     * any recording for session managers, otherwise recordings with a published format
     * (like the recordings list on the session page).
     * @param Session[] $sessions
     * @return array<int, true> session id => true
     */
    private function getSessionIdsWithVisibleRecordings(array $sessions): array
    {
        $formats = $this->svc->getRecordingFormats($sessions);

        $recordIds = [];
        foreach ($formats as $records) {
            foreach (array_keys($records) as $recordId) {
                $recordIds[] = (string) $recordId;
            }
        }
        if ($recordIds === []) {
            return [];
        }

        $published = [];
        $rows = RecordingFormat::find()
            ->select(['record_id', 'format_type'])
            ->where(['record_id' => $recordIds, 'published' => RecordingFormat::STATE_PUBLISHED])
            ->asArray()
            ->all();
        foreach ($rows as $row) {
            $published[$row['record_id']][$row['format_type']] = true;
        }

        $ids = [];
        foreach ($sessions as $session) {
            $records = $formats[$session->id] ?? [];
            if ($records === []) {
                continue;
            }
            if ($session->canAdminister()) {
                $ids[$session->id] = true;
                continue;
            }
            foreach ($records as $recordId => $types) {
                foreach ($types as $type) {
                    if (isset($published[$recordId][$type])) {
                        $ids[$session->id] = true;
                        continue 3;
                    }
                }
            }
        }
        return $ids;
    }

    /**
     * Whether the current user may see the session at all, regardless of join permissions.
     *
     * Needed as soon as sessions of other containers are listed: JoinSession is allowed for
     * everybody by default, also for non-members of private spaces.
     */
    private function isVisible(Session $session): bool
    {
        if (!$session->content->canView()) {
            return false;
        }

        $container = $session->content->container;

        // Content::canView() lets public content of a private space through, but the
        // space itself is closed to non-members (see core SpaceController behavior)
        if (
            $container instanceof Space
            && $container->visibility == Space::VISIBILITY_NONE
            && !$container->isMember()
            && !Yii::$app->user->isAdmin()
        ) {
            return false;
        }

        // Profiles of disabled, unapproved or deleted accounts can't be opened
        if ($container instanceof User && $container->status != User::STATUS_ENABLED) {
            return false;
        }

        return true;
    }
}
