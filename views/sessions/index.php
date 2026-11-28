<?php
/**
 * View: List and manage BBB sessions for a container or globally.
 *
 * Variables:
 * @var SessionsFilter $filter          Active filter
 * @var array          $groups          [['container' => Space|User|null, 'rows' => [['model' => Session, 'running' => bool,
 *                                      'lastEndedAt' => int|null, 'recentlyEnded' => bool, …]]]]
 * @var bool           $grouped         Whether each group gets its own section
 * @var int            $totalCount      Number of sessions in the selected container(s), before filtering
 * @var array|null     $containerFilter Options of the container dropdown, null to hide it:
 *                                      ['global' => bool, 'spaces' => Space[], 'users' => User[]]
 * @var bool           $showSearch      Whether to show the search field
 * @var array          $topicOptions    Topics to offer: [topic id => ['name' => string, 'count' => int]], empty to hide
 * @var array          $filterButtons   Filter buttons to show: [key => ['active' => bool, 'count' => int, 'toggled' => SessionsFilter]]
 * @var int            $highlightId     ID of the session to highlight (optional)
 */

use humhub\helpers\Html;
use humhub\modules\space\models\Space;
use humhub\modules\ui\icon\widgets\Icon;
use humhub\modules\user\models\User;
use k7zz\humhub\bbb\models\SessionsFilter;
use k7zz\humhub\bbb\permissions\ManageSession;
use k7zz\humhub\bbb\widgets\SessionCard;
use yii\helpers\Url;

$this->setPageTitle(Yii::t('BbbModule.base', 'Sessions'));

$contextContainer = $this->context->contentContainer;

$createUrl = $contextContainer
    ? $contextContainer->createUrl('/bbb/session/create')
    : Url::to('/bbb/session/create');

$canCreate = $contextContainer
    ? $contextContainer->can(ManageSession::class)
    : Yii::$app->user->can(ManageSession::class);

$configUrl = null;
if ($contextContainer && $canCreate) {
    $configUrl = $contextContainer->createUrl('/bbb/container-config');
} elseif (!$contextContainer && Yii::$app->user->isAdmin()) {
    $configUrl = Url::to(['/bbb/config']);
}

$filterUrl = fn(SessionsFilter $f) => $contextContainer
    ? $contextContainer->createUrl('/bbb/sessions/index', $f->toQueryParams())
    : Url::to(array_merge(['/bbb/sessions/index'], $f->toQueryParams()));

$buttonTexts = [
    'running' => [
        'play-circle',
        Yii::t('BbbModule.base', 'Running now'),
        Yii::t('BbbModule.base', 'Sessions with a meeting in progress'),
    ],
    'ended' => [
        'history',
        Yii::t('BbbModule.base', 'Recently ended'),
        Yii::t('BbbModule.base', 'Last meeting ended within the past {days} days', ['days' => SessionsFilter::RECENTLY_ENDED_DAYS]),
    ],
    'moderated' => [
        'key',
        Yii::t('BbbModule.base', 'Moderated by me'),
        Yii::t('BbbModule.base', 'Sessions you join as moderator'),
    ],
    'created' => [
        'pencil',
        Yii::t('BbbModule.base', 'Created by me'),
        Yii::t('BbbModule.base', 'Sessions you created'),
    ],
    'public' => [
        'unlock',
        Yii::t('BbbModule.base', 'Public'),
        Yii::t('BbbModule.base', 'Sessions guests can join via public link, without login'),
    ],
    'recorded' => [
        'film',
        Yii::t('BbbModule.base', 'With recordings'),
        Yii::t('BbbModule.base', 'Sessions with recordings you can watch'),
    ],
];

$resetUrl = $filterUrl($filter->reset());

$selectOption = fn(SessionsFilter $target, string $label, bool $selected) => Html::tag('option', Html::encode($label), [
    'value' => $filterUrl($target),
    'selected' => $selected,
]);
$containerOption = fn(string $value, string $label) => $selectOption(
    $filter->with(['container' => $value]),
    $label,
    $filter->container === $value
);

// The search is a plain GET form: the action loses its query string, so the other
// filters (and on installs without pretty URLs the container) go into hidden fields
$searchUrlParts = parse_url($filterUrl($filter->with(['q' => ''])));
parse_str($searchUrlParts['query'] ?? '', $searchHiddenFields);

$showFilterBar = $containerFilter !== null || $showSearch || $topicOptions !== [] || $filterButtons !== [];

$shownCount = array_sum(array_map(fn($g) => count($g['rows']), $groups));

// Without a context container (global overview), each tile uses its session's own
// container so that URLs are built with the correct space/user prefix.
$renderRows = function (array $rows) use ($highlightId, $contextContainer): string {
    $html = '<div class="row g-3">';
    foreach ($rows as $row) {
        $html .= SessionCard::widget([
            'session' => $row['model'],
            'running' => $row['running'],
            'contentContainer' => $contextContainer ?? $row['model']->content->container,
            'highlightId' => $highlightId ?? 0,
            'lastEndedAt' => $row['recentlyEnded'] ? $row['lastEndedAt'] : null,
        ]);
    }
    $html .= '</div>';
    return $html;
};
?>
<div class="container-fluid container-bbb-sessions">
    <div class="card mb-3 bg-white">
        <div class="card-header d-flex align-items-center flex-wrap gap-2">

            <h1 class="mb-0 me-auto"><?= Yii::t('BbbModule.base', 'Conference sessions') ?></h1>

            <?php if ($canCreate): ?>
                <?= Html::a(
                    Icon::get('plus') . ' ' . Yii::t('BbbModule.base', 'Create session'),
                    $createUrl,
                    ['class' => 'btn btn-secondary', 'style' => 'margin: 10px']
                ); ?>
            <?php endif; ?>

            <?php if ($configUrl): ?>
                <?= Html::a(
                    Icon::get('cog') . ' ' . Yii::t('BbbModule.base', 'Module configuration'),
                    $configUrl,
                    ['class' => 'btn btn-sm btn-outline-secondary']
                ); ?>
            <?php endif; ?>

        </div>

        <?php if ($showFilterBar): ?>
        <div class="card-body d-flex align-items-center flex-wrap gap-2 bbb-sessions-filter" role="group"
            aria-label="<?= Html::encode(Yii::t('BbbModule.base', 'Filter sessions')) ?>">

            <?php if ($containerFilter !== null): ?>
                <select class="form-select form-select-sm bbb-sessions-select-filter"
                    aria-label="<?= Html::encode(Yii::t('BbbModule.base', 'Show sessions of')) ?>">
                    <?php if ($containerFilter['global']): ?>
                        <?= $containerOption(SessionsFilter::CONTAINER_GLOBAL, Yii::t('BbbModule.base', 'Global sessions')) ?>
                    <?php endif; ?>
                    <?= $containerOption(SessionsFilter::CONTAINER_ALL, Yii::t('BbbModule.base', 'All sessions')) ?>
                    <?php if ($containerFilter['spaces']): ?>
                        <optgroup label="<?= Html::encode(Yii::t('BbbModule.base', 'Spaces')) ?>">
                            <?php foreach ($containerFilter['spaces'] as $space): ?>
                                <?= $containerOption($space->guid, $space->displayName) ?>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if ($containerFilter['users']): ?>
                        <optgroup label="<?= Html::encode(Yii::t('BbbModule.base', 'Profiles')) ?>">
                            <?php foreach ($containerFilter['users'] as $user): ?>
                                <?= $containerOption($user->guid, $user->displayName) ?>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
            <?php endif; ?>

            <?php if ($showSearch): ?>
                <form method="get" action="<?= Html::encode($searchUrlParts['path'] ?? '') ?>"
                    class="bbb-sessions-search" role="search">
                    <?php foreach ($searchHiddenFields as $name => $value): ?>
                        <?= Html::hiddenInput($name, $value) ?>
                    <?php endforeach; ?>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><?= Icon::get('search') ?></span>
                        <input type="search" name="q" class="form-control" value="<?= Html::encode($filter->q) ?>"
                            placeholder="<?= Html::encode(Yii::t('BbbModule.base', 'Search…')) ?>"
                            aria-label="<?= Html::encode(Yii::t('BbbModule.base', 'Search sessions')) ?>">
                        <?php if ($filter->q !== ''): ?>
                            <?= Html::a(Icon::get('times'), $filterUrl($filter->with(['q' => ''])), [
                                'class' => 'btn btn-outline-secondary',
                                'title' => Yii::t('BbbModule.base', 'Clear search'),
                                'aria-label' => Yii::t('BbbModule.base', 'Clear search'),
                            ]) ?>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($topicOptions !== []): ?>
                <select class="form-select form-select-sm bbb-sessions-select-filter"
                    aria-label="<?= Html::encode(Yii::t('BbbModule.base', 'Topic')) ?>">
                    <?= $selectOption($filter->with(['topic' => null]), Yii::t('BbbModule.base', 'All topics'), $filter->topic === null) ?>
                    <?php foreach ($topicOptions as $topicId => $topic): ?>
                        <?= $selectOption(
                            $filter->with(['topic' => $topicId]),
                            $topic['name'] . ' (' . $topic['count'] . ')',
                            $filter->topic === $topicId
                        ) ?>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <?php $resetLink = $filter->isNarrowed() ? Html::a(
                Icon::get('times') . ' ' . Yii::t('BbbModule.base', 'Reset filters'),
                $resetUrl,
                ['class' => 'btn btn-sm btn-link']
            ) : ''; ?>

            <?php if ($filterButtons !== []): ?>
                <?php // Full width, so the filter buttons always start on a line of their own ?>
                <div class="d-flex align-items-center flex-wrap gap-2 w-100">
                    <?php foreach ($filterButtons as $key => $button): ?>
                        <?php [$icon, $label, $title] = $buttonTexts[$key]; ?>
                        <?= Html::a(
                            Icon::get($icon) . ' ' . Html::encode($label)
                            . ' <span class="badge rounded-pill bbb-filter-count">' . $button['count'] . '</span>',
                            $filterUrl($button['toggled']),
                            [
                                'class' => 'btn btn-sm rounded-pill ' . ($button['active'] ? 'btn-primary' : 'btn-outline-secondary'),
                                'title' => $title,
                                'aria-current' => $button['active'] ? 'true' : null,
                            ]
                        ) ?>
                    <?php endforeach; ?>
                    <?= $resetLink ?>
                </div>
            <?php else: ?>
                <?= $resetLink ?>
            <?php endif; ?>

        </div>
        <?php endif; ?>
    </div>

    <?php if ($shownCount === 0): ?>

        <div class="alert alert-info">
            <?php if ($totalCount > 0 && $filter->isNarrowed()): ?>
                <?= Yii::t('BbbModule.base', 'No conference sessions match the selected filters.') ?>
                <?= Html::a(Yii::t('BbbModule.base', 'Reset filters'), $resetUrl, ['class' => 'alert-link']) ?>
            <?php else: ?>
                <?= Yii::t('BbbModule.base', 'No conference sessions found.') ?>
                <?php if ($canCreate): ?>
                    <?= Yii::t('BbbModule.base', 'You can create a new session by clicking the button above.') ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>

    <?php elseif ($grouped): ?>

        <?php foreach ($groups as $group): ?>
            <?php if (empty($group['rows'])) {
                continue;
            } ?>
            <?php $container = $group['container']; ?>
            <div class="card mb-4 bbb-section">
                <div class="card-header bg-light text-dark">
                    <h2 class="mb-0">
                        <?php if ($container === null): ?>
                            <?= Icon::get('globe') ?>
                            <?= Yii::t('BbbModule.base', 'Global sessions') ?>
                        <?php else: ?>
                            <?php $img = $container->getImage(); ?>
                            <?php if ($img->exists()): ?>
                                <img src="<?= Html::encode($img->getUrl()) ?>" class="bbb-avatar" alt="">
                            <?php else: ?>
                                <?= Icon::get($container instanceof Space ? 'users' : 'user') ?>
                            <?php endif; ?>
                            <?= Html::encode($container->displayName) ?>
                        <?php endif; ?>
                    </h2>
                </div>
                <div class="card-body bg-white">
                    <?= $renderRows($group['rows']) ?>
                </div>
            </div>
        <?php endforeach; ?>

    <?php else: ?>

        <?= $renderRows($groups[0]['rows'] ?? []) ?>

    <?php endif; ?>
</div>
<?php

$this->registerCss(<<<CSS
.card.bbb-section {
    border-left: 4px solid var(--bs-dark);
}
.bbb-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    object-fit: cover;
    flex-shrink: 0;
}
.bbb-sessions-filter .bbb-sessions-select-filter {
    width: auto;
    max-width: 100%;
}
.bbb-sessions-filter .bbb-sessions-search {
    flex: 0 1 16rem;
    min-width: 10rem;
}
.bbb-sessions-filter .bbb-filter-count {
    background-color: rgba(127, 127, 127, 0.25);
    color: inherit;
    margin-left: 0.125rem;
}
CSS);

$this->registerJs("
    if (top != self) top.location.href = location.href;
", \yii\web\View::POS_HEAD);

$this->registerJs(<<<JS

    const highlighted = document.querySelector('.card-bbb-sessions.highlight');

    if (highlighted) {
        highlighted.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });
    }

    // Each option of the container and topic dropdowns holds the URL of its filtered list
    document.querySelectorAll('.bbb-sessions-select-filter').forEach(function (select) {
        select.addEventListener('change', function () {
            humhub.require('client').redirect(this.value);
        });
    });

    // Search via PJAX like the other filters; an empty search term is left out of the URL
    document.querySelectorAll('.bbb-sessions-search').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const params = new URLSearchParams(new FormData(form));
            if (!params.get('q').trim()) {
                params.delete('q');
            }
            const query = params.toString();
            humhub.require('client').redirect(form.getAttribute('action') + (query ? '?' + query : ''));
        });
    });
JS
    ,
    \yii\web\View::POS_READY
);
?>
