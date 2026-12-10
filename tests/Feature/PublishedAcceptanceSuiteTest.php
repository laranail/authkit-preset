<?php

declare(strict_types=1);

namespace Tests\Feature;

// The published acceptance suite, run here against the workbench exactly as an application runs it.
// The file is loaded from stubs/ rather than copied, so what this run proves is what is published.
require_once dirname(__DIR__, 2) . '/stubs/tests/Feature/AuthKit/AuthKitAcceptanceTest.php';

final class PublishedAcceptanceSuiteTest extends AuthKit\AuthKitAcceptanceTest {}
