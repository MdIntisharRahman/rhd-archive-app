<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Listener;

use OCA\RhdBridgeArchive\AppInfo\Application;
use OCA\RhdBridgeArchive\Service\ArchiveGuardContext;
use OCA\RhdBridgeArchive\Service\ArchiveService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\BeforeNodeCreatedEvent;
use OCP\Files\ForbiddenException;
use OCP\IConfig;

/**
 * Opt-in guard that blocks raw manual folder/file creation inside managed RHD division
 * archive roots above the final leaf folders, steering users to "+ New -> New Bridge Archive Entry".
 *
 * Disabled by default. Enable via:
 *   php occ config:app:set rhd_bridge_archive_entry_app enforce_guard --value=1
 *
 * @template-implements IEventListener<BeforeNodeCreatedEvent>
 */
class ArchiveGuardListener implements IEventListener {
	public function __construct(
		private IConfig $config,
		private ArchiveGuardContext $guardContext,
	) {
	}

	/**
	 * @throws ForbiddenException
	 */
	public function handle(Event $event): void {
		if (!($event instanceof BeforeNodeCreatedEvent)) {
			return;
		}

		// Opt-in via app config flag (default '0')
		if ($this->config->getAppValue(Application::APP_ID, 'enforce_guard', '0') !== '1') {
			return;
		}

		// Always allow writes triggered internally by ArchiveController / OcsArchiveController
		if ($this->guardContext->isBypassed()) {
			return;
		}

		$node = $event->getNode();
		$rawPath = $node->getPath();

		// Extract user-relative path after /{userId}/files/
		$relPath = $this->extractUserFilesPath($rawPath);
		if ($relPath === null) {
			return;
		}

		// Always allow raw WebDAV writes into ACQForm Data / acqform_data
		$acqMount = ArchiveService::ACQFORM_MOUNT;
		if (
			$relPath === 'acqform_data'
			|| str_starts_with($relPath, 'acqform_data/')
			|| $relPath === $acqMount
			|| str_starts_with($relPath, $acqMount . '/')
		) {
			return;
		}
		foreach (ArchiveService::EXECUTIVE_MOUNTS as $execMount) {
			if (
				str_starts_with($relPath, $execMount . '/acqform_data')
				|| str_starts_with($relPath, $execMount . '/' . $acqMount)
			) {
				return;
			}
		}

		if (!$this->isInsideProtectedArchiveRoot($relPath)) {
			return;
		}

		// Allow normal file/subfolder creation INSIDE any standard document folder (or legacy Attachment Documents)
		$allowedDocFolders = array_merge(array_values(ArchiveService::DOCUMENT_FOLDERS), [ArchiveService::LEAF_ATTACHMENTS]);
		$segments = explode('/', $relPath);
		// Remove the node itself to inspect its parent chain
		array_pop($segments);
		foreach ($segments as $seg) {
			if (in_array($seg, $allowedDocFolders, true)) {
				return;
			}
		}

		throw new ForbiddenException(
			'Direct creation inside the RHD Bridge Design Archive hierarchy is restricted. ' .
			'Please use "+ New -> New Bridge Archive Entry" to provision standardized folders, ' .
			'or upload files inside one of the standard document folders (Scanned Drawings, CAD, Borelogs and Geotechnical, Analysis Files, Official Correspondence).',
			false
		);
	}

	private function extractUserFilesPath(string $fullPath): ?string {
		$trimmed = ltrim($fullPath, '/');
		$parts = explode('/', $trimmed, 3);
		if (count($parts) < 3 || $parts[1] !== 'files') {
			return null;
		}
		return trim($parts[2], '/');
	}

	private function isInsideProtectedArchiveRoot(string $relPath): bool {
		foreach (array_keys(ArchiveService::DIVISION_MOUNTS) as $mountName) {
			if ($relPath === $mountName || str_starts_with($relPath, $mountName . '/')) {
				return true;
			}
		}
		foreach (ArchiveService::EXECUTIVE_MOUNTS as $execMount) {
			if ($relPath === $execMount || str_starts_with($relPath, $execMount . '/')) {
				return true;
			}
		}
		return false;
	}
}
