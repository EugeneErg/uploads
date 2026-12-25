<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use RuntimeException;

/** The header Upload-Metadata is not what the protocol says. */
final class BadMetadata extends RuntimeException {}
