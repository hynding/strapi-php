<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Utils;

/** Thrown when an entry of an all-required release fails, so nothing of the release is kept. */
final class AllRequiredFailed extends \RuntimeException
{
}
