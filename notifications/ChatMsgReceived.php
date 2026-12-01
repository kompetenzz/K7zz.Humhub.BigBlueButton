<?php

namespace k7zz\humhub\bbb\notifications;

use humhub\helpers\Html;
use humhub\modules\notification\components\BaseNotification;
use humhub\modules\user\models\User;
use k7zz\humhub\bbb\models\SessionMeetingChat;
use Yii;

/**
 * Notifies session moderators when a chat message is received (off-meeting or live).
 *
 * originator = user who sent the message (null = anonymous BBB participant → no notification)
 * source     = SessionMeetingChat record — HumHub only persists source_class/source_pk,
 *              so the message text must live in the source, not in a runtime property
 */
class ChatMsgReceived extends BaseNotification
{
    public $moduleId = 'bbb';

    protected function category()
    {
        return new ChatReceivedCategory();
    }

    public function getUrl(): string
    {
        return $this->source->session->getUrl();
    }

    public function getMailSubject(): string
    {
        return Yii::t('BbbModule.base', '{displayName} sent a BBB chat message in: {title}', [
            'displayName' => $this->originator->displayName,
            'title' => $this->source->session->title,
        ]);
    }

    public function html(): string
    {
        return '<i class="fa fa-comment"></i> ' . Yii::t('BbbModule.base', '{displayName} wrote in BBB session "{title}": {message}', [
            'displayName' => Html::tag('strong', Html::encode($this->originator->displayName)),
            'title' => Html::encode($this->source->session->title),
            'message' => Html::encode(mb_strimwidth($this->source->message, 0, 80, '…')),
        ]);
    }

    /**
     * Notify all moderators of the chat's session about a new chat message.
     *
     * Recipients are Session::getModerators(): explicit bbb_session_user moderators
     * plus moderators by permission (ManageSession) — global admins on global sessions,
     * space owner/admins on space sessions, the profile owner on profile sessions.
     * No notification is sent if $originator is null (anonymous BBB participant);
     * the originator is also excluded by sendBulk itself.
     */
    public static function notifyModerators(SessionMeetingChat $chat, ?User $originator): void
    {
        if ($originator === null) {
            return;
        }
        $session = $chat->session;
        if ($session === null) {
            return;
        }

        static::instance()
            ->from($originator)
            ->about($chat)
            ->sendBulk($session->getModerators());
    }
}
