<?php

/**
 * THis module provides integration with BigBlueButton for video conferencing.
 * It allows users to create and join meetings, manage permissions, and handle meeting data.
 * It includes controllers for managing meetings, a service for handling meeting logic,
 * and permissions for starting and joining meetings.
 */

namespace k7zz\humhub\bbb;

use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use k7zz\humhub\bbb\models\Session;
use Yii;
use humhub\modules\content\components\ContentContainerModule;
use k7zz\humhub\bbb\permissions\{
    ManageSession,
    StartSession,
    JoinSession
};
use k7zz\humhub\bbb\services\SessionService;
use yii\helpers\Url;

class Module extends ContentContainerModule
{
    /** Major versions of the BBB server, see getBbbVersion() */
    public const BBB_VERSION_3 = 3;
    public const BBB_VERSION_4 = 4;
    public const BBB_VERSIONS = [self::BBB_VERSION_3, self::BBB_VERSION_4];

    public $guid = 'bbb';
    public $controllerNamespace = __NAMESPACE__ . '\controllers';
    public $resourcesPath = 'resources';

    public function init()
    {
        parent::init();
        Yii::$container->set(SessionService::class);
    }

    /**
     * Major version of the configured BBB server (global setting "bbbVersion").
     * Determines the meeting layouts offered and how a running meeting is checked
     * for being usable. Defaults to 3, so existing installations keep their behaviour.
     */
    public function getBbbVersion(): int
    {
        $version = (int) $this->settings->get('bbbVersion', self::BBB_VERSION_3);
        return in_array($version, self::BBB_VERSIONS, true) ? $version : self::BBB_VERSION_3;
    }

    public function getContentContainerTypes()
    {
        return [
            Space::class,
            User::class,
        ];
    }

    /**
     * @inheritdoc
     */
    public function getContainerPermissions($contentContainer = null)
    {
        return [new ManageSession(), new StartSession(), new JoinSession()];
    }

    /**
     * @inheritdoc
     */
    public function getContentClasses(): array
    {
        return [Session::class];
    }


    public function getPermissions($contentContainer = null)
    {
        return [new ManageSession(), new StartSession(), new JoinSession()];
    }

    public function getConfigUrl()
    {
        return Url::to(['/bbb/config/']);
    }
    /**
     * @inheritdoc
     */
    public function getContentContainerConfigUrl(ContentContainerActiveRecord $container)
    {
        return $container->createUrl('/bbb/container-config');
    }
    /**
     * @inheritdoc
     */
    public function getContentContainerDescription(ContentContainerActiveRecord $container)
    {
        if ($container instanceof Space) {
            return Yii::t('BbbModule.base', 'Adds sessions to this space.');
        } elseif ($container instanceof User) {
            return Yii::t('BbbModule.base', 'Adds sessions to your profile.');
        }
        return Yii::t('BbbModule.base', 'Adds sessions to this container.');
    }
}
