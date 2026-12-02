<?php

declare(strict_types=1);

namespace Livewire\Features\SupportFileUploads;

use Exception;

/**
 * Stand-in for the real Livewire exception so the package tests can throw it
 * without depending on Livewire. Only declared when Livewire is not installed.
 */
if (! class_exists(MissingFileUploadsTraitException::class)) {
    class MissingFileUploadsTraitException extends Exception {}
}
