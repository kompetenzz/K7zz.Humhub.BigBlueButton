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
use humhub\modules\user\components\User as UserComponent;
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
            [['enabled', 'public_join', 'allow_recording', 'show_in_sidebar', 'is_space_default', 'start_chat_minimized', 'start_participants_minimized', 'start_presentation_hidden', 'notify_on_start', 'integrate_bbb_chat'], 'boolean'],
            [['public_token'], 'string', 'max' => 64],
            ['layout', 'required'],
            ['layout', 'in', 'range' => Layouts::values()],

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
