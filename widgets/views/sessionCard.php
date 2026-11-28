<?php
/**
 * Widget view: Single session as a card element.
 *
 * The whole card links to the session detail page (stretched link on the title);
 * status badge and action buttons sit above that link and stay clickable.
 *
 * @var k7zz\humhub\bbb\models\Session $session           The session model
 * @var bool   $running                                   Whether the session is currently running
 * @var int    $highlightId                               ID of the session to highlight
 * @var string $isRunningUrl                             URL to check if the session is running (for polling)
 * @var int|null $lastEndedAt                            When the last meeting ended, if recently (replaces "Offline")
 * @var \humhub\modules\content\components\ContentContainerActiveRecord|null $contentContainer  The content container (space/user) or null
 */
use humhub\helpers\Html;
use humhub\modules\ui\icon\widgets\Icon;
use k7zz\humhub\bbb\assets\BBBAssets;

BBBAssets::register(view: $this);
$routePrefix = '/bbb/session';
if ($this->context->contentContainer) {
    $routePrefix = $this->context->contentContainer->createUrl($routePrefix);
}
$highlightClass = $session->id === $highlightId ? 'highlight' : '';
$imageUrl = $session->getImageUrl();
$detailsLink = $routePrefix . '/' . $session->name;
$startUrl = $routePrefix . '/start/' . $session->name . '?embed=0';
$joinUrl = $routePrefix . '/join/' . $session->name;
$editUrl = $routePrefix . '/edit/' . $session->name;
$canStart = $session->canStart();
$chatEnabled = (bool) (Yii::$app->getModule('bbb')->settings->get('integrateBbbChat') ?? false)
    && (bool) $session->integrate_bbb_chat;

?>

<div id="sessioncard-<?= $session->id ?>"
    class="col-lg-3 col-md-4 col-sm-6 col-12 card-bbb-sessions <?= $highlightClass ?>"
    data-bbb-check-state="<?= Html::encode($isRunningUrl) ?>">
    <div class="card h-100 bbb-session-tile">

        <div class="bbb-tile-status">
            <span class="badge bg-success bbb-live-badge bbb-running" style="display: <?= $running ? '' : 'none' ?>;">
                <span class="bbb-live-dot"></span>
                <?= Yii::t('BbbModule.base', 'Live') ?>
            </span>
            <span class="badge bbb-live-badge bbb-offline-badge bbb-waiting" style="display: <?= $running ? 'none' : '' ?>;"
                <?= $lastEndedAt ? 'title="' . Html::encode(Yii::$app->formatter->asDatetime($lastEndedAt, 'short')) . '"' : '' ?>>
                <span class="bbb-live-dot bbb-live-dot--off"></span>
                <?= $lastEndedAt
                    ? Html::encode(Yii::t('BbbModule.base', 'Ended {time}', ['time' => Yii::$app->formatter->asRelativeTime($lastEndedAt)]))
                    : Yii::t('BbbModule.base', 'Offline') ?>
            </span>
        </div>

        <?= $this->renderFile('@bbb/views/session/_sessionDetails.php', [
            'session' => $session,
            'running' => $running,
            'imageUrl' => $imageUrl,
            'linkUrl' => $detailsLink,
            'stretchedLink' => true,
            'stateIcons' => false,
            'top' => false,
        ]) ?>

        <div class="card-footer bbb-tile-actions">
            <div class="bbb-tile-primary">
                <div class="bbb-waiting" style="display: <?= $running ? 'none' : '' ?>;">
                    <?php if ($canStart): ?>
                        <?= Html::a(
                            Icon::get('video-camera') . ' ' . Yii::t('BbbModule.base', 'Start'),
                            '#',
                            [
                                'class' => 'btn btn-primary btn-sm w-100 bbb-launch-window',
                                'data-url' => $startUrl,
                                'title' => Yii::t('BbbModule.base', 'Start session'),
                            ]
                        ) ?>
                    <?php else: ?>
                        <?= Html::a(
                            Icon::get('clock') . ' ' . Yii::t('BbbModule.base', 'Enter waitingroom'),
                            '#',
                            [
                                'class' => 'btn btn-outline-primary btn-sm w-100 bbb-launch-window',
                                'data-url' => $joinUrl,
                                'title' => Yii::t('BbbModule.base', 'Enter the waitingroom until the session starts'),
                            ]
                        ) ?>
                    <?php endif; ?>
                </div>
                <div class="bbb-running" style="display: <?= $running ? '' : 'none' ?>;">
                    <?= Html::a(
                        Icon::get('sign-in') . ' ' . Yii::t('BbbModule.base', 'Join now'),
                        '#',
                        [
                            'class' => 'btn btn-success btn-sm w-100 bbb-launch-window',
                            'data-url' => $joinUrl,
                            'title' => Yii::t('BbbModule.base', 'Join session'),
                        ]
                    ) ?>
                </div>
            </div>
            <?php if ($chatEnabled): ?>
                <?= Html::a(Icon::get('comments'), $detailsLink . '#bbb-chat-box-' . $session->id, [
                    'class' => 'btn btn-light btn-sm',
                    'title' => Yii::t('BbbModule.base', 'Session chat'),
                    'aria-label' => Yii::t('BbbModule.base', 'Session chat'),
                ]) ?>
            <?php endif; ?>
            <?php if ($session->canAdminister()): ?>
                <?= Html::a(Icon::get('pencil'), $editUrl, [
                    'class' => 'btn btn-light btn-sm',
                    'title' => Yii::t('BbbModule.base', 'Edit session'),
                    'aria-label' => Yii::t('BbbModule.base', 'Edit session'),
                ]) ?>
            <?php endif; ?>
            <?= Html::a(Icon::get('chevron-right'), $detailsLink, [
                'class' => 'btn btn-light btn-sm',
                'title' => Yii::t('BbbModule.base', 'View session details'),
                'aria-label' => Yii::t('BbbModule.base', 'View session details'),
            ]) ?>
        </div>
    </div>
</div>
