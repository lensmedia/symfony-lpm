<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle\Package\Itec;

final readonly class Features
{
    public function __construct(
        public bool $isScreenOnly = false,
        public bool $hasAudio = false,
        public bool $hasCalculator = false,
        public bool $showFeedForward = false,
        public bool $showAchievablePoints = false,
        public bool $hasAdditionalTime = false,
    ) {
    }

    /**
     * @param array<string, bool> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['is_screen_only'] ?? false,
            $data['has_audio'] ?? false,
            $data['has_calculator'] ?? false,
            $data['show_feed_forward'] ?? false,
            $data['show_achievable_points'] ?? false,
            $data['has_additional_time'] ?? false,
        );
    }
}
