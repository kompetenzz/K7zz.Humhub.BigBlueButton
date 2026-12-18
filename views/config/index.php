<?php
/**
 * View: Global BBB module settings form.
 *
 * @var k7zz\humhub\bbb\models\forms\SettingsForm $model  The settings form model
 */

use humhub\widgets\form\ActiveForm;
use k7zz\humhub\bbb\Module;
use humhub\modules\ui\icon\widgets\Icon;
use yii\helpers\Url;
$url = Url::to('/bbb/sessions');
?>

<div class="card">
    <div class="card-header d-flex align-items-center">
        <span class="me-auto"><?= Yii::t('BbbModule.config', '<strong>Bigbluebutton</strong> Integration') ?></span>
        <a href="<?= $url ?>" class="btn btn-sm btn-outline-primary">
            <?= Icon::get('video-camera') ?> <?= Yii::t('BbbModule.config', 'Go to sessions') ?>
        </a>
    </div>

    <div class="card-body">
        <div class="clearfix">
            <h4><?= Yii::t('BbbModule.config', 'Settings') ?></h4>
            <div class="help-block">
                <?= Yii::t('BbbModule.config', 'On this page you can configure general settings of your Bigbluebutton integration.') ?>
            </div>
        </div>

        <hr>

        <?php $form = ActiveForm::begin() ?>
        <div class="card-body">
            <h3><?= Yii::t('BbbModule.config', 'API Settings') ?></h3>
            <div class="help-block">
                <?= Yii::t('BbbModule.config', 'To guarantee correct functionality, please use BigBlueButton >= 3.0.19 and make sure that the webhooks feature of your BigBlueButton Server is enabled.') ?>
            </div>

            <?= $form->field($model, 'bbbUrl')
                ->textInput(options: ['placeholder' => 'https://bbb.example.org/bigbluebutton/']); ?>

            <?= $form->field($model, 'bbbSecret')
                ->passwordInput(['autocomplete' => 'new-password']); ?>

            <?= $form->field($model, 'bbbVersion')
                ->dropDownList([
                    Module::BBB_VERSION_3 => 'BigBlueButton 3',
                    Module::BBB_VERSION_4 => 'BigBlueButton 4',
                ])
                ->hint(Yii::t('BbbModule.config', 'Major version of your BigBlueButton server. It determines the meeting layouts offered in the session settings and how the module checks that a running meeting is still usable. After switching, sessions with a layout of the other version start with the default layout until you choose another one.')) ?>


            <h3><?= Yii::t('BbbModule.config', 'Chat Integration') ?></h3>
            <?= Yii::t('BbbModule.config', 'Will not work without functioning webhooks feature of your BigBlueButton Server.') ?>
            <?= $form->field($model, 'integrateBbbChat')
                ->checkbox()
                ->hint(Yii::t('BbbModule.config', 'Enables a persistent session chat on session pages. Messages can be written before, during and after meetings and are synchronised with BBB chat in real time.')) ?>

            <h3><?= Yii::t('BbbModule.config', 'Navigation') ?></h3>
            <?= $form->field($model, 'addNavItem')
                ->checkbox(); ?>

            <div id="bbb-nav-admin-hint" class="alert alert-info"
                style="display: <?= $model->addNavItem ? 'none' : '' ?>;">
                <?= Yii::t('BbbModule.config', 'When the navigation entry is disabled, administrators will still find a <strong>Sessions</strong> link in the administration menu.') ?>
            </div>

            <?= $form->field($model, 'navItemLabel')
                ->textInput() ?>

            <?= $form->field($model, 'navItemSortOrder')
                ->textInput(['type' => 'number', 'min' => 1, 'max' => 99999])
                ->hint(Yii::t('BbbModule.config', 'Position of the navigation item in the menu. Lower = further up/left. Default = 1000.')) ?>
                
            </div>

            <button class="btn btn-primary" data-ui-loader><?= Yii::t('base', 'Save') ?></button>

            <?php ActiveForm::end() ?>
  
            <script>  
                document.getElementById('settingsform-addnavitem').addEventListener('change', function () {
                    document.getElementById('bbb-nav-admin-hint').style.display = this.checked ? 'none' : '';
                });
        </script>
    </div>

    

</div>