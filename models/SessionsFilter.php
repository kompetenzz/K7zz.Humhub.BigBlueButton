<?php

namespace k7zz\humhub\bbb\models;

/**
 * Filters of the sessions overview, read from and written to the query string.
 *
 * The container selects whose sessions are listed (global overview only), all other
 * filters narrow that list down. Defaults are left out of URLs.
 */
class SessionsFilter
{
    public const CONTAINER_GLOBAL = 'global';
    public const CONTAINER_ALL = 'all';

    public const STATUS_RUNNING = 'running';
    public const STATUS_ENDED = 'ended';

    /** A session counts as recently ended if its last meeting ended within this many days */
    public const RECENTLY_ENDED_DAYS = 7;

    /** The search field is offered once more sessions than this are listed */
    public const SEARCH_MIN_SESSIONS = 8;

    private const MAX_QUERY_LENGTH = 100;

    /** Boolean filters, in display order */
    public const TOGGLES = ['moderated', 'created', 'public', 'recorded'];

    /** @var string global, all or the guid of a space/profile */
    public string $container = self::CONTAINER_GLOBAL;
    /** @var string empty, running or ended */
    public string $status = '';
    /** Only sessions the current user moderates */
    public bool $moderated = false;
    /** Only sessions the current user created */
    public bool $created = false;
    /** Only sessions with a public join link */
    public bool $public = false;
    /** Only sessions with recordings the current user can see */
    public bool $recorded = false;
    /** Only sessions with this topic */
    public ?int $topic = null;
    /** Search term for title, description, topics and space/profile name */
    public string $q = '';

    public static function fromQueryParams(array $params): self
    {
        $filter = new self();

        $container = $params['container'] ?? null;
        // Toggle of the former "All sessions" view
        if ($container === null && ($params['view'] ?? null) === self::CONTAINER_ALL) {
            $container = self::CONTAINER_ALL;
        }
        if (is_string($container) && $container !== '') {
            $filter->container = $container;
        }

        $status = $params['status'] ?? '';
        if (in_array($status, [self::STATUS_RUNNING, self::STATUS_ENDED], true)) {
            $filter->status = $status;
        }

        foreach (self::TOGGLES as $toggle) {
            $filter->$toggle = !empty($params[$toggle]);
        }

        $topic = filter_var($params['topic'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $filter->topic = $topic !== false ? $topic : null;

        if (is_string($params['q'] ?? null)) {
            $filter->q = mb_substr(trim($params['q']), 0, self::MAX_QUERY_LENGTH);
        }

        return $filter;
    }

    /**
     * @return array query parameters, without defaults
     */
    public function toQueryParams(): array
    {
        $params = [
            'container' => $this->container !== self::CONTAINER_GLOBAL ? $this->container : null,
            'q' => $this->q !== '' ? $this->q : null,
            'topic' => $this->topic,
            'status' => $this->status !== '' ? $this->status : null,
        ];
        foreach (self::TOGGLES as $toggle) {
            $params[$toggle] = $this->$toggle ? 1 : null;
        }
        return array_filter($params, fn($value) => $value !== null);
    }

    /**
     * Returns a copy with the given properties changed.
     */
    public function with(array $changes): self
    {
        $copy = clone $this;
        foreach ($changes as $property => $value) {
            $copy->$property = $value;
        }
        return $copy;
    }

    /**
     * Returns a copy that keeps only the container.
     */
    public function reset(): self
    {
        return (new self())->with(['container' => $this->container]);
    }

    /**
     * Whether anything narrows the list down (the container doesn't count).
     */
    public function isNarrowed(): bool
    {
        return $this->toQueryParams() !== $this->reset()->toQueryParams();
    }

    /**
     * Whether a row of the overview passes all filters but the container.
     * @param array $row ['model' => Session, 'running' => bool, 'recentlyEnded' => bool, 'moderated' => bool,
     *                   'created' => bool, 'recorded' => bool, 'topicIds' => int[], 'searchText' => string]
     */
    public function matches(array $row): bool
    {
        if ($this->status === self::STATUS_RUNNING && !$row['running']) {
            return false;
        }
        if ($this->status === self::STATUS_ENDED && !$row['recentlyEnded']) {
            return false;
        }
        if ($this->moderated && !$row['moderated']) {
            return false;
        }
        if ($this->created && !$row['created']) {
            return false;
        }
        if ($this->public && !$row['model']->public_join) {
            return false;
        }
        if ($this->recorded && !$row['recorded']) {
            return false;
        }
        if ($this->topic !== null && !in_array($this->topic, $row['topicIds'], true)) {
            return false;
        }
        if ($this->q !== '' && mb_stripos($row['searchText'], $this->q) === false) {
            return false;
        }
        return true;
    }
}
