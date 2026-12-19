<?php

namespace App\Support;

/**
 * One step of the admin guide for an age group. State is 'done', 'current' or 'upcoming'.
 */
final readonly class CompetitionCategoryGuideStep
{
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $state,
        public ?string $actionLabel,
        public ?string $url,
    ) {}

    public function withState(string $state): self
    {
        return new self($this->key, $this->label, $this->description, $state, $this->actionLabel, $this->url);
    }
}
