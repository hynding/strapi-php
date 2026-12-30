<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Utils;

/** Thrown at the end of a dry run so the transaction around it rolls back. */
final class DryRunRollback extends \RuntimeException
{
}
