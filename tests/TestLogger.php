<?php

declare(strict_types=1);

namespace Britt\Tests;

/**
 * Collects log messages so tests can check warnings.
 */
final class TestLogger extends \SimpleLogger{

	/** @var string[] */
	public array $messages = [];

	public function log($level, $message){
		$this->messages[] = $level . ": " . $message;
	}

	public function logException(\Throwable $e, $trace = null){
		$this->messages[] = "exception: " . $e->getMessage();
	}
}
