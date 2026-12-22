<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Service;

/**
 * Request-scoped guard bypass context so internal ArchiveController and
 * OcsArchiveController writes always pass ArchiveGuardListener.
 */
class ArchiveGuardContext {
	private int $bypassDepth = 0;

	public function isBypassed(): bool {
		return $this->bypassDepth > 0;
	}

	/**
	 * Execute a callback with ArchiveGuardListener temporarily bypassed.
	 *
	 * @template T
	 * @param callable(): T $callback
	 * @return T
	 */
	public function runBypassed(callable $callback): mixed {
		$this->bypassDepth++;
		try {
			return $callback();
		} finally {
			$this->bypassDepth = max(0, $this->bypassDepth - 1);
		}
	}
}
