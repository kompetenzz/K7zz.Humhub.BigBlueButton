<?php
namespace k7zz\humhub\bbb\enums;

use k7zz\humhub\bbb\Module;

/**
 * Meeting layouts (create parameter "meetingLayout").
 *
 * BBB 4.0 dropped the four layouts of BBB 3 and has a single unified layout
 * plus a few niche layouts for hybrid scenarios. Which ones are offered depends
 * on the configured BBB version (Module::getBbbVersion()). A stored layout of the
 * other version is replaced by the version's default (normalize()), so switching
 * the version back and forth doesn't lose anything.
 */
class Layouts
{
    // BBB 3
    public const CUSTOM_LAYOUT = 'CUSTOM_LAYOUT';
    public const SMART_LAYOUT = 'SMART_LAYOUT';
    public const PRESENTATION_FOCUS = 'PRESENTATION_FOCUS';
    public const VIDEO_FOCUS = 'VIDEO_FOCUS';

    // BBB 4
    public const UNIFIED_LAYOUT = 'UNIFIED_LAYOUT';
    public const CAMERAS_ONLY = 'CAMERAS_ONLY';
    public const PRESENTATION_ONLY = 'PRESENTATION_ONLY';
    public const PARTICIPANTS_AND_CHAT_ONLY = 'PARTICIPANTS_AND_CHAT_ONLY';
    public const MEDIA_ONLY = 'MEDIA_ONLY';

    /** Layouts per BBB version, the first one is the default */
    private const BY_VERSION = [
        Module::BBB_VERSION_3 => [
            self::CUSTOM_LAYOUT,
            self::SMART_LAYOUT,
            self::PRESENTATION_FOCUS,
            self::VIDEO_FOCUS,
        ],
        Module::BBB_VERSION_4 => [
            self::UNIFIED_LAYOUT,
            self::CAMERAS_ONLY,
            self::PRESENTATION_ONLY,
            self::PARTICIPANTS_AND_CHAT_ONLY,
            self::MEDIA_ONLY,
        ],
    ];

    /**
     * Layouts offered for the given BBB version (default: the configured one).
     * @return string[]
     */
    public static function values(?int $bbbVersion = null): array
    {
        return self::BY_VERSION[self::version($bbbVersion)];
    }

    /**
     * All layouts of all BBB versions, i.e. every value a session may have stored.
     * @return string[]
     */
    public static function all(): array
    {
        return array_merge(...array_values(self::BY_VERSION));
    }

    public static function defaultLayout(?int $bbbVersion = null): string
    {
        return self::values($bbbVersion)[0];
    }

    /**
     * Returns the layout if the BBB version supports it, else the version's default.
     */
    public static function normalize(?string $layout, ?int $bbbVersion = null): string
    {
        return in_array($layout, self::values($bbbVersion), true) ? $layout : self::defaultLayout($bbbVersion);
    }

    public static function options(?int $bbbVersion = null): array
    {
        $labels = [
            self::CUSTOM_LAYOUT => \Yii::t('BbbModule.base', 'Custom Layout'),
            self::SMART_LAYOUT => \Yii::t('BbbModule.base', 'Smart Layout'),
            self::PRESENTATION_FOCUS => \Yii::t('BbbModule.base', 'Presentation Focus'),
            self::VIDEO_FOCUS => \Yii::t('BbbModule.base', 'Video Focus'),
            self::UNIFIED_LAYOUT => \Yii::t('BbbModule.base', 'Unified Layout'),
            self::CAMERAS_ONLY => \Yii::t('BbbModule.base', 'Cameras only'),
            self::PRESENTATION_ONLY => \Yii::t('BbbModule.base', 'Presentation only'),
            self::PARTICIPANTS_AND_CHAT_ONLY => \Yii::t('BbbModule.base', 'Participants and chat only'),
            self::MEDIA_ONLY => \Yii::t('BbbModule.base', 'Media only'),
        ];
        return array_intersect_key($labels, array_flip(self::values($bbbVersion)));
    }

    public static function descriptions(?int $bbbVersion = null): array
    {
        $descriptions = [
            self::CUSTOM_LAYOUT => \Yii::t('BbbModule.base', 'User defined layout'),
            self::SMART_LAYOUT => \Yii::t('BbbModule.base', 'Automagically adjusts the layout based on the number of participants and shared content'),
            self::PRESENTATION_FOCUS => \Yii::t('BbbModule.base', 'Set focus on shared content'),
            self::VIDEO_FOCUS => \Yii::t('BbbModule.base', 'Set focus on video participants'),
            self::UNIFIED_LAYOUT => \Yii::t('BbbModule.base', 'Standard layout with presentation, cameras, participants list and chat'),
            self::CAMERAS_ONLY => \Yii::t('BbbModule.base', 'Shows only the cameras, e.g. for a screen in the room of a hybrid meeting'),
            self::PRESENTATION_ONLY => \Yii::t('BbbModule.base', 'Shows only the presentation, e.g. for a projector in the room'),
            self::PARTICIPANTS_AND_CHAT_ONLY => \Yii::t('BbbModule.base', 'Shows only the participants list and the chat'),
            self::MEDIA_ONLY => \Yii::t('BbbModule.base', 'Shows presentation and cameras without participants list and chat'),
        ];
        return array_intersect_key($descriptions, array_flip(self::values($bbbVersion)));
    }

    private static function version(?int $bbbVersion): int
    {
        if ($bbbVersion !== null && isset(self::BY_VERSION[$bbbVersion])) {
            return $bbbVersion;
        }
        /** @var Module $module */
        $module = \Yii::$app->getModule('bbb');
        return $module->getBbbVersion();
    }
}
