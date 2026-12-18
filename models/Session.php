<?php
namespace k7zz\humhub\bbb\models;
use Yii;
use humhub\modules\content\components\ContentActiveRecord;
use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\libs\BasePermission;
use yii\db\ActiveQuery;
use yii\helpers\Url;
use humhub\modules\file\converter\PreviewImage;
use humhub\modules\file\models\File;
use humhub\modules\space\models\Membership;
use humhub\modules\space\models\Space;
use humhub\modules\user\components\PermissionManager;
use humhub\modules\user\components\User as UserComponent;
use humhub\modules\user\models\Group;
use humhub\modules\user\models\GroupUser;
use humhub\modules\user\models\User;
use humhub\modules\content\widgets\richtext\RichText;
use k7zz\humhub\bbb\assets\BBBAssets;
use k7zz\humhub\bbb\widgets\WallEntry;
use k7zz\humhub\bbb\enums\Layouts;
use k7zz\humhub\bbb\permissions\{
    ManageSession,
    StartSession,
    JoinSession
};

/**
 * ActiveRecord model for a BigBlueButton session in HumHub.
 *
 * Represents a video session/meeting, including permissions, metadata, and image handling.
 *
 * @property int    $id
 * @property string $uuid
 * @property string $moderator_pw
 * @property bool   $notify_on_start
 * @property bool   $show_moderators
 * ...
 */
class Session extends ContentActiveRecord
{
    /** @var string The module ID for this model. */
    protected $moduleId = 'bbb';
    /** @var PreviewImage|null Output image for the session (if set). */
    public $outputImage = null;

    public const ROLE_NAMES = [
        'moderator' => 'moderator',
        'attendee' => 'attendee'
    ];

    /**
     * Handles image preview after loading the model.
     */
    public function afterFind()
    {
        parent::afterFind();
        if ($this->image_file_id !== null) {
            $image = $this->getImageFile();
            $previewImage = new PreviewImage();
            if ($previewImage->applyFile($image)) {
                $this->outputImage = $previewImage;
            }
        }
        if ($this->camera_bg_image_file_id !== null) {
            $bg_image = $this->getCameraBgImageFile();
            $previewImage = new PreviewImage();
        }
    }

    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return 'bbb_session';
    }

    /** @var string|null Wall entry class (optional). */
    public $wallEntryClass = WallEntry::class; // optional, falls keine Wall-Darstellung

    /** @var bool Whether to auto-add to wall (optional). */
    public $autoAddToWall = true; // optional


    public function getUrl()
    {
        $route = '/bbb/session/index';
        return $this->content->container
            ? $this->content->container->createUrl($route, ['id' => $this->id])
            : Url::to([$route, 'id' => $this->id]);
    }

    /**
     * Returns the URL of the session image, or of the default image if none is set.
     * @return string
     */
    public function getImageUrl(): string
    {
        return $this->outputImage ? $this->outputImage->getUrl() : static::getDefaultImageUrl();
    }

    /**
     * Returns the URL of the session image for guests (public join page), or of the default image if none is set.
     * Guests cannot access the regular file download, so the public download action is used.
     * @return string
     */
    public function getPublicImageUrl(): string
    {
        return $this->image_file_id
            ? Url::to(['/bbb/public/download', 'id' => $this->id, 'type' => 'image', 'inline' => true])
            : static::getDefaultImageUrl();
    }

    /**
     * Returns the URL of the default session image.
     * @return string
     */
    public static function getDefaultImageUrl(): string
    {
        /** @var BBBAssets $bundle */
        $bundle = Yii::$app->assetManager->getBundle(BBBAssets::class);
        return $bundle->getAssetUrl('images/conference.png');
    }

    /**
     * @inheritdoc
     */
    public function getIcon()
    {
        return 'fa-video-camera';
    }

    /**
     * Returns the display name for the session content.
     * @return string
     */
    public function getContentName()
    {
        return $this->title ?: Yii::t('BbbModule.base', 'A live session');
    }

    /**
     * Returns the description for the session content.
     * @return string
     */
    public function getContentDescription()
    {
        return $this->description ?: Yii::t('BbbModule.base', 'Live video session with BigBlueButton');
    }

    // Searchable Attributes / Information
    public function getSearchAttributes()
    {
        $attrs = array(
            'title' => $this->title,
            'description' => $this->description
        );
        $ts = [];
        foreach ($this->content->tags as $tag) {
            if ($tag->module_id === 'topic') {
                $ts[] = $tag->name;
            }
        }
        $attrs['topics'] = implode(' ', $ts);
        return $attrs;
    }

    /**
     * Checks if the given user (or current user) can administer the session.
     * @param UserComponent|null $user
     * @return bool
     */
    public function canAdminister(?UserComponent $user = null): bool
    {
        $user ??= Yii::$app->user;

        if ($this->content->canEdit($user->identity)) {
            return true; //  globale bzw. Container-Permission
        }

        return $this->can($user, ManageSession::class);
    }

    /** darf $user diese Session starten? */
    public function canStart(?UserComponent $user = null): bool
    {
        $user ??= Yii::$app->user;

        if ($this->canAdminister($user)) {
            return true; //  globale bzw. Container-Permission
        }

        if ($this->join_can_start && $this->hasJoinPermission($user)) {
            return true; //  dürfen immer starten, wenn sie beitreten können
        }

        return $this->hasStartPermission($user);
    }

    private function hasStartPermission(?UserComponent $user = null): bool
    {
        $user ??= Yii::$app->user;

        if ($this->can($user, StartSession::class)) {
            return true; //  globale bzw. Container-Permission
        }

        $pivot = SessionUser::findOne(['session_id' => $this->id, 'user_id' => $user->id]);
        return $pivot ? (bool) $pivot->can_start : false;
    }

    /** darf $user beitreten? */
    public function canJoin(?UserComponent $user = null): bool
    {
        $user ??= Yii::$app->user;

        if ($this->canStart($user)) {
            return true; //  dürfen immer beitreten
        }

        return $this->hasJoinPermission($user);
    }

    private function hasJoinPermission(?UserComponent $user = null): bool
    {
        $user ??= Yii::$app->user;

        if ($this->can($user, JoinSession::class)) {
            return true; //  globale bzw. Container-Permission
        }

        $pivot = SessionUser::findOne(['session_id' => $this->id, 'user_id' => $user->id]);
        return $pivot ? (bool) $pivot->can_join : false;
    }

    public function isModerator(?UserComponent $user = null): bool
    {
        $user ??= Yii::$app->user;
        if ($this->can($user, ManageSession::class)) {
            return true; //  globale bzw. Container-Permission
        }
        if ($this->join_can_moderate && $this->canJoin($user)) {
            return true; //  dürfen immer starten, wenn sie beitreten können
        }

        $pivot = SessionUser::findOne(['session_id' => $this->id, 'user_id' => $user->id]);
        return $pivot !== null
            && ($pivot->role === self::ROLE_NAMES['moderator'] || $this->join_can_moderate);
    }

    private function can(?UserComponent $user, BasePermission|string $permission): bool
    {
        $user ??= Yii::$app->user;

        // Kein Container → prüfe globale Berechtigung
        if (!$this->content || !$this->content->container) {
            return $user->can($permission);
        }
        $container = $this->content->container;
        if ($container instanceof ContentContainerActiveRecord && $container->can($permission, ['user' => $user])) {
            return true;
        }

        return false;
    }

    public function rules(): array
    {
        return [
            [['uuid', 'name', 'moderator_pw', 'attendee_pw', 'creator_user_id'], 'required'],
            [['uuid', 'name', 'title', 'moderator_pw', 'attendee_pw'], 'string', 'max' => 255],
            [['description'], 'string'],
            [['uuid'], 'unique'],
            [
                [
                    'creator_user_id',
                    'contentcontainer_id',
                    'created_at',
                    'updated_at',
                    'deleted_at',
                    'ord',
                    'image_file_id',
                    'camera_bg_image_file_id',
                    'presentation_file_id',
                    'presentation_preview_file_id',
                ],
                'integer'
            ],
            [['enabled', 'public_join', 'allow_recording', 'show_in_sidebar', 'is_space_default', 'start_chat_minimized', 'start_participants_minimized', 'start_presentation_hidden', 'notify_on_start', 'integrate_bbb_chat', 'show_moderators'], 'boolean'],
            [['public_token'], 'string', 'max' => 64],
            ['layout', 'required'],
            // Layouts of all BBB versions: a session keeps its layout when the configured
            // version changes (see Layouts::normalize()), SessionForm offers only the current ones
            ['layout', 'in', 'range' => Layouts::all()],

        ];
    }
    public function getSessionUsers(): ActiveQuery
    {
        return $this->hasMany(SessionUser::class, ['session_id' => 'id']);
    }
    public function getUsers(): ActiveQuery
    {
        return $this->hasMany(User::class, ['id' => 'user_id'])->via('sessionUsers');
    }
    public function getAttendeeUsers(): ActiveQuery
    {
        return $this->hasMany(User::class, ['id' => 'user_id'])
            ->via('sessionUsers', function (ActiveQuery $q) {
                $q->andWhere(['role' => self::ROLE_NAMES['attendee']]);
            });
    }
    public function getModeratorUsers(): ActiveQuery
    {
        return $this->hasMany(User::class, ['id' => 'user_id'])
            ->via('sessionUsers', function (ActiveQuery $q) {
                $q->andWhere(['role' => self::ROLE_NAMES['moderator']]);
            });
    }

    /**
     * All users responsible for this session: the explicitly selected moderators
     * (bbb_session_user role=moderator) plus everyone holding the ManageSession
     * permission for the session's container — global admins on global sessions,
     * space owner/admins on space sessions, the profile owner on profile sessions.
     *
     * Deliberately excludes users who may moderate only because "Join can moderate"
     * is enabled (join_can_moderate) — those are covered by isModerator() instead.
     *
     * Single source of truth for notifications (ChatMsgReceived, RecordingReady,
     * WebhookMissing) and for the moderator display on tile/details (getDisplayedModerators()).
     */
    public function getModerators(): ActiveQuery
    {
        return User::find()->where(['or',
            ['in', User::tableName() . '.id',
                SessionUser::find()->select('user_id')->where([
                    'session_id' => $this->id,
                    'role' => self::ROLE_NAMES['moderator'],
                ])],
            ['in', User::tableName() . '.id',
                $this->findPermissionModerators()->select(User::tableName() . '.id')],
        ]);
    }

    /**
     * Whether "Show moderators" shows the note "all invitees" instead of names,
     * because everybody who may join also moderates ("Join can moderate").
     */
    public function showsAllInviteesAsModerators(): bool
    {
        return $this->show_moderators && $this->join_can_moderate;
    }

    /**
     * Moderators to list on the session page and tile ("Show moderators"):
     * all responsible users (see getModerators()).
     *
     * Empty if the option is off or with "Join can moderate" (see showsAllInviteesAsModerators()).
     * Disabled and deleted accounts are skipped.
     *
     * @return User[]
     */
    public function getDisplayedModerators(): array
    {
        if (!$this->show_moderators || $this->join_can_moderate) {
            return [];
        }

        return $this->getModerators()
            ->joinWith('profile')
            ->andWhere([User::tableName() . '.status' => User::STATUS_ENABLED])
            ->orderBy(['profile.firstname' => SORT_ASC, 'profile.lastname' => SORT_ASC, User::tableName() . '.username' => SORT_ASC])
            ->all();
    }

    /**
     * Users holding the ManageSession permission for this session's container, i.e. the
     * users isModerator() grants moderation by permission.
     *
     * Resolved per role/group instead of per user, so it stays cheap for large spaces.
     * Mirrors the core permission checks: Space::getUserGroup() for spaces,
     * User::getUserGroup() for profiles and PermissionManager::getSubjectGroups() globally.
     */
    private function findPermissionModerators(): ActiveQuery
    {
        $permission = new ManageSession();
        $container = $this->content->container ?? null;
        $query = User::find();
        $userId = User::tableName() . '.id';

        // Profile: only the profile owner ("self") can hold the permission
        if ($container instanceof User) {
            return $container->getPermissionManager($container)->can($permission)
                ? $query->andWhere([$userId => $container->id])
                : $query->andWhere('0=1');
        }

        if ($container instanceof Space) {
            $pm = $container->getPermissionManager();
            $allowed = array_values(array_filter(
                [Space::USERGROUP_OWNER, Space::USERGROUP_ADMIN, Space::USERGROUP_MODERATOR, Space::USERGROUP_MEMBER],
                fn($group) => $pm->getGroupState($group, $permission) == BasePermission::STATE_ALLOW
            ));
            $assignable = Membership::getAssignableUserGroups();
            $ownerId = (int) $container->created_by;

            $roleCondition = ['or'];
            $roleGroups = array_values(array_intersect($allowed, $assignable));
            if ($roleGroups !== []) {
                $roleCondition[] = ['group_id' => $roleGroups];
            }
            if (in_array(Space::USERGROUP_MEMBER, $allowed, true)) {
                // Unknown or legacy roles count as plain members
                $roleCondition[] = ['not in', 'group_id', $assignable];
                $roleCondition[] = ['group_id' => null];
            }

            $condition = ['or'];
            if (in_array(Space::USERGROUP_OWNER, $allowed, true)) {
                $condition[] = ['user_id' => $ownerId];
            }
            if (count($roleCondition) > 1) {
                // The owner always counts as owner, whatever role the membership says
                $condition[] = ['and', ['!=', 'user_id', $ownerId], $roleCondition];
            }
            if (count($condition) === 1) {
                return $query->andWhere('0=1');
            }

            return $query->andWhere([
                $userId => Membership::find()
                    ->select('user_id')
                    ->where(['space_id' => $container->id, 'status' => Membership::STATUS_MEMBER])
                    ->andWhere($condition),
            ]);
        }

        // Global session: members of allowed groups, subgroups inherit their parent's permissions
        $pm = new PermissionManager();
        $allowedGroupIds = [];
        foreach (Group::find()->all() as $group) {
            if ($pm->getGroupState($group, $permission) == BasePermission::STATE_ALLOW) {
                $allowedGroupIds[] = $group->id;
            }
        }
        if ($allowedGroupIds === []) {
            return $query->andWhere('0=1');
        }
        $allowedGroupIds = array_merge(
            $allowedGroupIds,
            Group::find()->select('id')->where(['parent_group_id' => $allowedGroupIds])->column()
        );

        return $query->andWhere([
            $userId => GroupUser::find()->select('user_id')->where(['group_id' => $allowedGroupIds]),
        ]);
    }

    public function getFile(string $ref): File|null
    {
        return $this
            ->hasOne(File::class, ['id' => $ref])
            ->one();
    }

    public function getCameraBgImageFile(): File|null
    {
        return $this->getFile('camera_bg_image_file_id');
    }

    public function getImageFile(): File|null
    {
        return $this->getFile('image_file_id');
    }

    public function getPresentationFile(): File|null
    {
        return $this->getFile('presentation_file_id');
    }

    public function getPresentationPreviewImageFile(): File|null
    {
        return $this
            ->hasOne(File::class, ['id' => 'presentation_preview_file_id'])
            ->one();
    }


    public function ensurePublicToken()
    {
        if (!$this->public_token) {
            $this->public_token = Yii::$app->security->generateRandomString(48);
        }
    }

    public function beforeSave($insert)
    {
        if ($this->public_join) {
            $this->ensurePublicToken();
        }
        return parent::beforeSave($insert);
    }

    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);

        RichText::postProcess($this->description, $this);
    }

}
