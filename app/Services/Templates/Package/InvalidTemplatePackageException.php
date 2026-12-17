<?php

declare(strict_types=1);

namespace App\Services\Templates\Package;

use RuntimeException;

/**
 * The uploaded file is not a usable template package. The message is
 * translated and safe to show to the user.
 */
class InvalidTemplatePackageException extends RuntimeException {}
