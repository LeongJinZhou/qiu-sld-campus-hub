<?php

namespace App\Services\Directory;

use RuntimeException;

/** A directory read that failed; the message is safe to show to the SLD officer and never holds the key. */
class DirectoryError extends RuntimeException {}
