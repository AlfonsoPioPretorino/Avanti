<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use RuntimeException;

/** The geocoding service could not answer (temporary): retry later. "Not found" is not a failure. */
final class GeocodingFailed extends RuntimeException {}
