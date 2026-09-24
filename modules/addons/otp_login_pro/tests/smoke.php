<?php
/**
 * Canonical dependency-free release smoke entry point.
 *
 * The version-specific checks live in release_1_1_smoke.php so future release
 * lines can replace the target without leaving stale assertions in the repo.
 */
require __DIR__ . '/release_1_1_smoke.php';
