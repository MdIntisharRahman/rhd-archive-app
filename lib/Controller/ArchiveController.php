<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Controller;

use InvalidArgumentException;
use OCA\RhdBridgeArchive\AppInfo\Application;
use OCA\RhdBridgeArchive\Service\ArchiveService;
use OCA\RhdBridgeArchive\Service\CatalogService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\CallbackResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\Files\NotPermittedException;
use OCP\IGroupManager;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

class ArchiveController extends Controller {
	public function __construct(
		IRequest $request,
		private ArchiveService $archiveService,
		private CatalogService $catalogService,
		private IGroupManager $groupManager,
		private LoggerInterface $logger,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function context(?string $current_path = null): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$mountCtx = $this->archiveService->getUserMountContext($this->userId);
			$resolved = null;
			if (!empty($mountCtx['allowedRoots'])) {
				$resolved = $this->archiveService->resolveTargetRoot($this->userId, $current_path);
			}

			return new DataResponse([
				'user_id' => $this->userId,
				'is_admin' => $this->groupManager->isAdmin($this->userId),
				'has_executive_mount' => $mountCtx['hasExecutiveMount'],
				'allowed_roots' => $mountCtx['rootOptions'],
				'resolved_root' => $resolved,
			]);
		} catch (Throwable $e) {
			$this->logger->error('Context error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[NoAdminRequired]
	public function catalog(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$catalog = $this->catalogService->getCatalog();
			$catalog['is_admin'] = $this->groupManager->isAdmin($this->userId);
			return new DataResponse($catalog);
		} catch (Throwable $e) {
			$this->logger->error('Catalog load error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[NoAdminRequired]
	public function check(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$payload = $this->request->getParams();
			$result = $this->archiveService->checkExists($this->userId, $payload);
			return new DataResponse($result);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotPermittedException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			$this->logger->error('Archive check error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[NoAdminRequired]
	public function commit(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$payload = $this->request->getParams();
			$uploadedFiles = self::extractUploadedFiles($this->request);
			$result = $this->archiveService->commit($this->userId, $payload, $uploadedFiles);
			return new DataResponse($result, Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotPermittedException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			$this->logger->error('Archive commit error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[NoAdminRequired]
	public function search(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$params = $this->request->getParams();
			$page = max(1, (int)($params['page'] ?? 1));
			$limit = max(1, min(200, (int)($params['limit'] ?? 50)));
			$result = $this->archiveService->search($this->userId, $params, $page, $limit);
			return new DataResponse($result);
		} catch (Throwable $e) {
			$this->logger->error('Archive search error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[NoAdminRequired]
	public function sync(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$stats = $this->archiveService->syncUserArchives($this->userId);
			return new DataResponse($stats);
		} catch (Throwable $e) {
			$this->logger->error('Archive sync error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[NoAdminRequired]
	public function export(): CallbackResponse {
		$userId = $this->userId;
		$params = $this->request->getParams();
		$filename = 'rhd_archive_export_' . gmdate('Ymd') . '.csv';

		$response = new CallbackResponse(function () use ($userId, $params): void {
			$out = fopen('php://output', 'wb');
			if ($out === false) {
				return;
			}
			// UTF-8 BOM for Microsoft Excel compatibility
			fwrite($out, "\xEF\xBB\xBF");

			$headers = [
				'ID',
				'Archive Root',
				'Work Mode',
				'Project Name',
				'Package No.',
				'Road Zone',
				'Road Circle',
				'Road Division',
				'Road Class',
				'Road Number',
				'Road Code',
				'Chainage (km)',
				'Chainage (m)',
				'Chainage',
				'Structure Type',
				'Phase',
				'GPS Easting',
				'GPS Northing',
				'Year',
				'Drawing No.',
				'Note No.',
				'Name of the Structure',
				'Relative Path',
				'Created By',
				'Created At (UTC)',
				'Updated At (UTC)',
			];
			fputcsv($out, $headers);

			if ($userId !== null) {
				$entries = $this->archiveService->getEntriesForExport($userId, $params);
				foreach ($entries as $entry) {
					$row = [
						(string)$entry->getId(),
						$entry->getArchiveRoot(),
						$entry->getWorkMode(),
						(string)($entry->getProjectName() ?? ''),
						(string)($entry->getPackageNo() ?? ''),
						$entry->getRoadZone(),
						$entry->getRoadCircle(),
						$entry->getRoadDivision(),
						$entry->getRoadClass(),
						$entry->getRoadNumber(),
						$entry->getFormattedRoadCode(),
						(string)$entry->getChainageKm(),
						(string)$entry->getChainageM(),
						$entry->getFormattedChainage(),
						$entry->getStructureType(),
						$entry->getPhaseNumber() !== null ? ('Phase ' . $entry->getPhaseNumber()) : '',
						(string)($entry->getGpsEasting() ?? ''),
						(string)($entry->getGpsNorthing() ?? ''),
						$entry->getEntryYear() !== null ? (string)$entry->getEntryYear() : '',
						(string)($entry->getDrawingNo() ?? ''),
						(string)($entry->getNoteNo() ?? ''),
						(string)($entry->getStructName() ?? ''),
						$entry->getRelativePath(),
						$entry->getCreatedBy(),
						gmdate('Y-m-d H:i:s', $entry->getCreatedAt()),
						gmdate('Y-m-d H:i:s', $entry->getUpdatedAt()),
					];

					fputcsv($out, array_map([self::class, 'escapeCsvCell'], $row));
				}
			}

			fclose($out);
		});

		$response->addHeader('Content-Type', 'text/csv; charset=utf-8');
		$response->addHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
		$response->addHeader('Cache-Control', 'no-store, no-cache, must-revalidate');

		return $response;
	}

	/**
	 * Neutralize spreadsheet formula injection (CSV/DDE injection) on cells starting with =, +, -, @, tab, or CR.
	 */
	public static function escapeCsvCell(string $value): string {
		if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Normalize single or multiple uploaded files from Nextcloud IRequest,
	 * supporting both per-category document folder keys and legacy `files`/`file`.
	 *
	 * @return array<int, array{name: string, tmp_name: string, error: int, size: int, target_folder?: string, subfolder?: string}>
	 */
	public static function extractUploadedFiles(IRequest $request): array {
		$files = [];
		$params = $request->getParams();

		// 1. Per-category uploads (files_scanned_drawings, files_cad, files_borelogs_geotech, files_analysis_files, files_correspondence)
		foreach (ArchiveService::DOCUMENT_FOLDERS as $key => $folderName) {
			$fieldKey = 'files_' . $key;
			$raw = $request->getUploadedFile($fieldKey);
			$subfolder = isset($params['subfolder_' . $key]) ? trim((string)$params['subfolder_' . $key]) : '';
			self::appendNormalizedFiles($files, $raw, $folderName, $subfolder !== '' ? $subfolder : null);
		}

		// 2. Legacy single-bucket uploads (files / file) for OCS API compatibility
		foreach (['files', 'file'] as $key) {
			$raw = $request->getUploadedFile($key);
			self::appendNormalizedFiles($files, $raw, null, null);
		}

		return $files;
	}

	/**
	 * @param array<int, array{name: string, tmp_name: string, error: int, size: int, target_folder?: string, subfolder?: string}> $files
	 */
	private static function appendNormalizedFiles(array &$files, mixed $raw, ?string $targetFolder, ?string $subfolder): void {
		if (!is_array($raw) || empty($raw)) {
			return;
		}

		if (isset($raw['name']) && is_array($raw['name'])) {
			$count = count($raw['name']);
			for ($i = 0; $i < $count; $i++) {
				$error = (int)($raw['error'][$i] ?? UPLOAD_ERR_NO_FILE);
				if ($error === UPLOAD_ERR_NO_FILE) {
					continue;
				}
				$entry = [
					'name' => (string)($raw['name'][$i] ?? 'upload.bin'),
					'tmp_name' => (string)($raw['tmp_name'][$i] ?? ''),
					'error' => $error,
					'size' => (int)($raw['size'][$i] ?? 0),
				];
				if ($targetFolder !== null) {
					$entry['target_folder'] = $targetFolder;
				}
				if ($subfolder !== null) {
					$entry['subfolder'] = $subfolder;
				}
				$files[] = $entry;
			}
		} elseif (isset($raw['name']) && is_string($raw['name'])) {
			$error = (int)($raw['error'] ?? UPLOAD_ERR_NO_FILE);
			if ($error !== UPLOAD_ERR_NO_FILE) {
				$entry = [
					'name' => $raw['name'],
					'tmp_name' => (string)($raw['tmp_name'] ?? ''),
					'error' => $error,
					'size' => (int)($raw['size'] ?? 0),
				];
				if ($targetFolder !== null) {
					$entry['target_folder'] = $targetFolder;
				}
				if ($subfolder !== null) {
					$entry['subfolder'] = $subfolder;
				}
				$files[] = $entry;
			}
		}
	}
}
