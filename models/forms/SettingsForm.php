<?php
namespace k7zz\humhub\bbb\models\forms;

use k7zz\humhub\bbb\Module;
use yii\base\Model;
use Yii;

/**
 * Form model for global BBB module settings.
 *
 * Used in ConfigController to load and save global settings like server URL and secret.
 *
 * Example usage:
 *   $model = new SettingsForm();
 *   if ($model->load($_POST) && $model->save()) ...
 *
 * @property string $bbbUrl     The BBB server URL
 * @property string $bbbSecret  The shared secret for BBB
 * @property int    $bbbVersion Major version of the BBB server (3 or 4)
 */
class SettingsForm extends SettingsBase
{
    public string $bbbUrl = '';
    /** @var string  Security salt / secret from BBB configuration */
    public string $bbbSecret = '';
    /**
     * Major version of the BBB server, see Module::getBbbVersion().
     * Not typed as int, the posted form value is a string.
     *
     * @var int|string
     */
    public $bbbVersion = Module::BBB_VERSION_3;
    public bool $integrateBbbChat = false;

    /**
     * @inheritdoc
     */
    public function rules(): array
    {
        return array_merge([
            [['bbbUrl', 'bbbSecret'], 'required'],
            ['bbbUrl', 'url', 'defaultScheme' => 'https'],
            ['bbbSecret', 'string', 'max' => 255],
            ['bbbVersion', 'default', 'value' => Module::BBB_VERSION_3],
            ['bbbVersion', 'in', 'range' => Module::BBB_VERSIONS],
            ['integrateBbbChat', 'boolean'],
        ], parent::rules());
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels(): array
    {
        return array_merge([
            'bbbUrl'           => Yii::t('BbbModule.config', 'Server URL'),
            'bbbSecret'        => Yii::t('BbbModule.config', 'Shared Secret'),
            'bbbVersion'       => Yii::t('BbbModule.config', 'BigBlueButton version'),
            'integrateBbbChat' => Yii::t('BbbModule.config', 'Enable session chat'),
        ], parent::attributeLabels());
    }

    /* ========== Laden & Speichern in HumHub-Settings ========== */

    /**
     * Loads values from the config table.
     */
    public function init()
    {
        $this->settings = Yii::$app->getModule('bbb')->settings;
        parent::init();
        $this->bbbUrl          = $this->settings->get('bbbUrl') ?? '';
        $this->bbbSecret       = $this->settings->get('bbbSecret') ?? '';
        $this->bbbVersion      = Yii::$app->getModule('bbb')->getBbbVersion();
        $this->integrateBbbChat = (bool) ($this->settings->get('integrateBbbChat') ?? false);
    }

    /**
     * Saves values to the config table after validation.
     * @return bool
     */
    public function save(): bool
    {
        if (!parent::save()) {
            return false;
        }
        if (!$this->validate()) {
            return false;
        }
        $this->settings->set('bbbUrl', $this->bbbUrl);
        $this->settings->set('bbbSecret', $this->bbbSecret);
        $this->settings->set('bbbVersion', (int) $this->bbbVersion);
        $this->settings->set('integrateBbbChat', $this->integrateBbbChat);
        return true;
    }
}
