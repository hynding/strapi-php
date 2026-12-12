<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Services;

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Validation\Values;

/** The plugin's settings (Settings › Releases): the default timezone a new release is scheduled in. */
final class Settings
{
    public function __construct(private readonly Strapi $strapi)
    {
    }

    /** @return array{defaultTimezone: string|null} */
    public function find(): array
    {
        $stored = $this->strapi->store()->get(['type' => 'plugin', 'name' => 'releases', 'key' => 'settings']);
        $timezone = is_array($stored) ? ($stored['defaultTimezone'] ?? null) : null;

        return ['defaultTimezone' => is_string($timezone) ? $timezone : null];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{defaultTimezone: string|null}
     */
    public function update(array $input): array
    {
        $settings = ['defaultTimezone' => Values::timezone($input, 'defaultTimezone')];
        $this->strapi->store()->set(['type' => 'plugin', 'name' => 'releases', 'key' => 'settings', 'value' => $settings]);

        return $settings;
    }
}
