<?php
use humhub\helpers\Html;
use humhub\modules\content\widgets\richtext\RichText;
use humhub\modules\topic\models\Topic;
use humhub\modules\topic\widgets\TopicBadge;
use humhub\modules\ui\icon\widgets\Icon;
use k7zz\humhub\bbb\widgets\LiveStats;

/* @var $this \yii\web\View */
/* @var $session \k7zz\humhub\bbb\models\Session */
/* @var $running bool */
/* @var $imageUrl string */
/* @var $top bool If we are in list context or as a fullpage view */
/* @var $linkUrl string|null URL to wrap image and title with, or null */
/* @var $stretchedLink bool|null Stretch the title link over the whole card instead of wrapping the image */
/* @var $stateIcons bool|null Show running/stopped icons next to the title (default true) */

$headingTag = $top ? 'h1' : 'h4';
$stretchedLink = !empty($linkUrl) && !empty($stretchedLink);
$stateIcons = $stateIcons ?? true;

?>


<?php if (!empty($linkUrl) && !$stretchedLink): ?>
    <a href="<?= Html::encode($linkUrl) ?>">
    <?php endif; ?>
    <img class="card-img-top" alt="<?= Html::encode($session->title) ?>" src="<?= Html::encode($imageUrl) ?>" />
    <?php if (!empty($linkUrl) && !$stretchedLink): ?>
    </a>
<?php endif; ?>

<div class="card-body">
    <?= Html::beginTag($headingTag, ['class' => 'card-title']) ?>
    <?php if (!empty($linkUrl)): ?>
        <a href="<?= Html::encode($linkUrl) ?>"
            class="text-body text-decoration-none<?= $stretchedLink ? ' stretched-link' : '' ?>"><?= Html::encode($session->title) ?></a>
    <?php else: ?>
        <?= Html::encode($session->title) ?>
    <?php endif; ?>
    <?php if ($session->is_space_default): ?>
        <span class="badge bg-secondary ms-1" title="<?= Yii::t('BbbModule.base', 'Space default session') ?>">
            <?= Yii::t('BbbModule.base', 'Default') ?>
        </span>
    <?php endif; ?>
    <span class="float-end">
        <?php if ($stateIcons): ?>
            <span class="text-success bbb-running" style="display: <?= $running ? '' : 'none' ?>;"
                title="<?= Yii::t('BbbModule.base', 'Running') ?>">
                <?= Icon::get('play') ?>
            </span>
            <span class="text-warning bbb-waiting" style="display: <?= $running ? 'none' : '' ?>;"
                title="<?= Yii::t('BbbModule.base', 'Stopped') ?>">
                <?= Icon::get('pause') ?>
            </span>
        <?php endif; ?>
        <?php if ($session->isModerator()): ?>
            <span class="text-info"
                title="<?= Yii::t('BbbModule.base', 'You are moderator') ?>"><?= Icon::get('key') ?></span>
        <?php endif; ?>
    </span>
    <?= Html::endTag($headingTag) ?>

    <?= LiveStats::widget(['session' => $session, 'running' => $running, 'cssClass' => 'mb-2']) ?>

    <?php if ($session->description): ?>
        <p class="card-text">
            <?= RichText::output($session->description) ?>
        </p>
    <?php endif; ?>

    <?php $topics = Topic::findByContent($session->content)->all(); ?>
    <?php if (!empty($topics)): ?>
        <div class="topic-label-list">
            <?php foreach ($topics as $topic): ?>
                <?= TopicBadge::forTopic($topic, $this->context->contentContainer) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>