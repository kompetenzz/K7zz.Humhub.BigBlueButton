<?php
use humhub\helpers\Html;
use humhub\modules\content\widgets\richtext\RichText;
use humhub\modules\topic\models\Topic;
use humhub\modules\topic\widgets\TopicBadge;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\user\models\User;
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
// "Show moderators": with "Join can moderate" a note replaces the names
$allInviteesModerate = $session->showsAllInviteesAsModerators();
$moderators = $allInviteesModerate ? [] : $session->getDisplayedModerators();
$moderatorsLabel = Yii::t('BbbModule.base', 'Moderators');
// Badges shown before the "+N" toggle, the rest is collapsed (hiding a single one is pointless)
$visibleModeratorCount = $top ? 3 : 2;
if (count($moderators) <= $visibleModeratorCount + 1) {
    $visibleModeratorCount = count($moderators);
}
$moderatorsRestId = uniqid('bbb-moderators-rest-');
$moderatorBadge = fn(User $user) => Html::a(
    Html::img($user->getImage()->getUrl(), ['class' => 'bbb-moderator-avatar', 'alt' => ''])
    . Html::tag('span', Html::encode($user->displayName), ['class' => 'bbb-moderator-name']),
    $user->getUrl(),
    ['class' => 'bbb-moderator-badge', 'title' => $user->displayName]
);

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

    <?php if ($allInviteesModerate || !empty($moderators)): ?>
        <div class="bbb-moderators mb-2" role="group" aria-label="<?= Html::encode($moderatorsLabel) ?>">
            <span class="bbb-moderators-icon text-muted" data-bs-toggle="tooltip"
                data-bs-title="<?= Html::encode($moderatorsLabel) ?>"><?= Icon::get('key') ?></span>
            <?php if ($allInviteesModerate): ?>
                <span class="bbb-moderator-badge bbb-moderator-badge--text">
                    <?= Html::encode(Yii::t('BbbModule.base', 'All invitees')) ?>
                </span>
            <?php else: ?>
                <?php foreach (array_slice($moderators, 0, $visibleModeratorCount) as $moderator): ?>
                    <?= $moderatorBadge($moderator) ?>
                <?php endforeach; ?>
                <?php if (count($moderators) > $visibleModeratorCount): ?>
                    <div class="collapse bbb-moderators-rest" id="<?= $moderatorsRestId ?>">
                        <?php foreach (array_slice($moderators, $visibleModeratorCount) as $moderator): ?>
                            <?= $moderatorBadge($moderator) ?>
                        <?php endforeach; ?>
                    </div>
                    <a href="#<?= $moderatorsRestId ?>" class="bbb-moderator-badge bbb-moderator-badge--text bbb-moderators-more"
                        role="button" data-bs-toggle="collapse" aria-expanded="false"
                        aria-controls="<?= $moderatorsRestId ?>"
                        title="<?= Html::encode(Yii::t('BbbModule.base', 'Show all moderators')) ?>">
                        <span class="bbb-more-collapsed">+<?= count($moderators) - $visibleModeratorCount ?></span>
                        <span class="bbb-more-expanded"><?= Icon::get('minus') ?></span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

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