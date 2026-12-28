<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Service;

use InvalidArgumentException;
use OCA\RhdBridgeArchive\Db\ArchiveEntry;
use OCA\RhdBridgeArchive\Db\ArchiveEntryMapper;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Shared core business logic for RHD Bridge Design Archive provisioning,
 * conflict resolution, metadata.json writing, RBAC-scoped search, and CSV export.
 */
class ArchiveService {
	public const FOLDER_SCANNED_DRAWINGS = 'Scanned Drawings';
	public const FOLDER_CAD = 'CAD';
	public const FOLDER_BORELOGS_GEOTECH = 'Borelogs and Geotechnical';
	public const FOLDER_ANALYSIS_FILES = 'Analysis Files';
	public const FOLDER_CORRESPONDENCE = 'Official Correspondence';

	// Legacy constants kept for backward compatibility with existing folders / OCS clients
	public const LEAF_CORRESPONDENCE = self::FOLDER_CORRESPONDENCE;
	public const LEAF_ATTACHMENTS = 'Attachment Documents';

	/**
	 * Ordered list of standard document folders created inside every bridge archive entry.
	 *
	 * @var array<string, string>
	 */
	public const DOCUMENT_FOLDERS = [
		'scanned_drawings' => self::FOLDER_SCANNED_DRAWINGS,
		'cad' => self::FOLDER_CAD,
		'borelogs_geotech' => self::FOLDER_BORELOGS_GEOTECH,
		'analysis_files' => self::FOLDER_ANALYSIS_FILES,
		'correspondence' => self::FOLDER_CORRESPONDENCE,
	];

	public const METADATA_FILENAME = 'metadata.json';

	public const EXECUTIVE_MOUNT = 'Archive 2026-~';

	/**
	 * Executive unified mounts.
	 */
	public const EXECUTIVE_MOUNTS = [
		'Archive 2026-~',
	];

	public const ACQFORM_MOUNT = 'ACQForm Data';

	/**
	 * Mapping from top-level division mount folder names to canonical archive_root keys.
	 */
	public const DIVISION_MOUNTS = [
		'Archive BDD-1' => 'BDD-1',
		'Archive BDD-2' => 'BDD-2',
		'Archive BDD-3' => 'BDD-3',
	];

	/**
	 * Mapping from canonical archive_root keys to executive sub-folder candidates under /Archive 2026-~ (=> /mnt/01_archive).
	 *
	 * @var array<string, string[]>
	 */
	public const EXECUTIVE_SUBROOT_CANDIDATES = [
		'BDD-1' => ['BDD-1', 'Archive BDD-1'],
		'BDD-2' => ['BDD-2', 'Archive BDD-2'],
		'BDD-3' => ['BDD-3', 'Archive BDD-3'],
		'acqform_data' => ['acqform_data', 'ACQForm Data'],
	];

	public const CANONICAL_LABELS = [
		'BDD-1' => 'Archive BDD-1 (BDD-1)',
		'BDD-2' => 'Archive BDD-2 (BDD-2)',
		'BDD-3' => 'Archive BDD-3 (BDD-3)',
		'acqform_data' => 'ACQForm Data (acqform_data)',
	];

	public function __construct(
		private IRootFolder $rootFolder,
		private ArchiveEntryMapper $entryMapper,
		private ArchiveGuardContext $guardContext,
		private CatalogService $catalogService,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Inspect the logged-in user's Nextcloud mounts and return accessible archive roots.
	 *
	 * @return array{
	 *     hasExecutiveMount: bool,
	 *     allowedRoots: string[],
	 *     mountMap: array<string, string>,
	 *     rootOptions: array<int, array{canonical: string, label: string, mountPath: string}>
	 * }
	 */
	public function getUserMountContext(string $userId): array {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$hasExecutive = false;
		$mountMap = [];

		// 1. Check executive unified mount (/Archive 2026-~)
		foreach (self::EXECUTIVE_MOUNTS as $execMountName) {
			try {
				$execNode = $userFolder->get($execMountName);
				if ($execNode instanceof Folder) {
					$hasExecutive = true;
					foreach (self::EXECUTIVE_SUBROOT_CANDIDATES as $canonical => $candidates) {
						$resolvedSub = $candidates[0];
						foreach ($candidates as $candidate) {
							if ($execNode->nodeExists($candidate)) {
								$resolvedSub = $candidate;
								break;
							}
						}
						$mountMap[$canonical] = '/' . $execMountName . '/' . $resolvedSub;
					}
					break;
				}
			} catch (NotFoundException) {
				// User does not have this executive mount
			}
		}

		// 2. Check isolated top-level division mounts
		foreach (self::DIVISION_MOUNTS as $mountName => $canonical) {
			try {
				$divNode = $userFolder->get($mountName);
				if ($divNode instanceof Folder && !isset($mountMap[$canonical])) {
					$mountMap[$canonical] = '/' . $mountName;
				}
			} catch (NotFoundException) {
				// Not mounted for this user
			}
		}

		// 3. Check standalone /ACQForm Data (or /acqform_data) mount for acqform_svc service account
		if (!isset($mountMap['acqform_data'])) {
			foreach ([self::ACQFORM_MOUNT, 'acqform_data'] as $acqCandidate) {
				try {
					$acqNode = $userFolder->get($acqCandidate);
					if ($acqNode instanceof Folder) {
						$mountMap['acqform_data'] = '/' . $acqCandidate;
						break;
					}
				} catch (NotFoundException) {
					// Not mounted
				}
			}
		}

		$rootOptions = [];
		foreach ($mountMap as $canonical => $mountPath) {
			$rootOptions[] = [
				'canonical' => $canonical,
				'label' => self::CANONICAL_LABELS[$canonical] ?? $canonical,
				'mountPath' => $mountPath,
			];
		}

		return [
			'hasExecutiveMount' => $hasExecutive,
			'allowedRoots' => array_keys($mountMap),
			'mountMap' => $mountMap,
			'rootOptions' => $rootOptions,
		];
	}

	/**
	 * Resolve which canonical root and Nextcloud mount path should be used for a given
	 * current Files directory path or explicit archive_root parameter.
	 *
	 * @return array{canonical: string, mountPath: string}
	 */
	public function resolveTargetRoot(string $userId, ?string $currentPath, ?string $requestedRoot = null): array {
		$ctx = $this->getUserMountContext($userId);
		if (empty($ctx['mountMap'])) {
			throw new NotPermittedException(
				'No RHD Bridge Design Archive mount is assigned to your account. Please contact your Nextcloud administrator.'
			);
		}

		// 1. Explicit archive_root wins if the user has access to it
		$req = trim((string)$requestedRoot);
		if ($req !== '') {
			$normalizedReq = $this->normalizeCanonicalRoot($req);
			if ($normalizedReq !== null && isset($ctx['mountMap'][$normalizedReq])) {
				return [
					'canonical' => $normalizedReq,
					'mountPath' => $ctx['mountMap'][$normalizedReq],
				];
			}
			throw new NotPermittedException('You do not have access to archive root: ' . $req);
		}

		// 2. Infer from current folder path in Nextcloud Files
		$cleanCurrent = '/' . trim((string)$currentPath, '/');
		if ($cleanCurrent !== '/') {
			// Match against executive sub-roots first (longer prefix)
			foreach ($ctx['mountMap'] as $canonical => $mountPath) {
				$normMount = '/' . trim($mountPath, '/');
				if ($cleanCurrent === $normMount || str_starts_with($cleanCurrent . '/', $normMount . '/')) {
					return [
						'canonical' => $canonical,
						'mountPath' => $normMount,
					];
				}
			}

			// Also check executive subfolder names inside /Archive 2026-~
			foreach (self::EXECUTIVE_MOUNTS as $execMountName) {
				if (str_starts_with($cleanCurrent . '/', '/' . $execMountName . '/')) {
					$rest = trim(substr($cleanCurrent, strlen('/' . $execMountName)), '/');
					$firstSeg = explode('/', $rest)[0] ?? '';
					foreach (self::EXECUTIVE_SUBROOT_CANDIDATES as $canonical => $candidates) {
						foreach ($candidates as $cand) {
							if (strcasecmp($firstSeg, $cand) === 0 && isset($ctx['mountMap'][$canonical])) {
								return [
									'canonical' => $canonical,
									'mountPath' => '/' . $execMountName . '/' . $firstSeg,
								];
							}
						}
					}
				}
			}
		}

		// 3. Default to the user's single mount if they only have one
		if (count($ctx['mountMap']) === 1) {
			$canonical = array_key_first($ctx['mountMap']);
			return [
				'canonical' => $canonical,
				'mountPath' => $ctx['mountMap'][$canonical],
			];
		}

		// 4. For multi-root users (executives), default to BDD-1 if available, otherwise first root
		$defaultCanonical = isset($ctx['mountMap']['BDD-1']) ? 'BDD-1' : array_key_first($ctx['mountMap']);
		return [
			'canonical' => $defaultCanonical,
			'mountPath' => $ctx['mountMap'][$defaultCanonical],
		];
	}

	/**
	 * Validate and normalize payload fields for check/commit.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function validatePayload(array $input): array {
		$workMode = strtolower(trim((string)($input['work_mode'] ?? 'zonal')));
		if (!in_array($workMode, ['zonal', 'project'], true)) {
			throw new InvalidArgumentException('Work Mode must be either "zonal" or "project".');
		}

		$projectName = null;
		$packageNo = null;
		if ($workMode === 'project') {
			$projectName = $this->sanitizeSegment((string)($input['project_name'] ?? ''), 'Project Name', 120, true);
			$packageNo = $this->sanitizeSegment((string)($input['package_no'] ?? ''), 'Package No.', 80, true);
		}

		$roadZone = $this->sanitizeSegment((string)($input['road_zone'] ?? ''), 'Road Zone', 120, true);
		$roadCircle = $this->sanitizeSegment((string)($input['road_circle'] ?? ''), 'Road Circle', 120, true);
		$roadDivision = $this->sanitizeSegment((string)($input['road_division'] ?? ''), 'Road Division', 120, true);

		$roadClass = strtoupper(trim((string)($input['road_class'] ?? '')));
		$allowedClasses = $this->catalogService->getAllowedValues('road_class');
		if (empty($allowedClasses)) {
			$allowedClasses = ['N', 'R', 'Z'];
		}
		if (!in_array($roadClass, $allowedClasses, true)) {
			throw new InvalidArgumentException('Road Class must be one of: ' . implode(', ', $allowedClasses));
		}

		$rawRoadNumber = $this->sanitizeSegment((string)($input['road_number'] ?? ''), 'Road Number', 40, true);
		$roadNumberClean = $this->stripRoadClassPrefix($roadClass, $rawRoadNumber);
		$roadCode = $roadClass . '-' . $roadNumberClean;

		// Chainage validation
		if (!isset($input['chainage_km']) || $input['chainage_km'] === '' || !is_numeric($input['chainage_km'])) {
			throw new InvalidArgumentException('Chainage (km) must be a non-negative integer.');
		}
		$chainageKm = (int)$input['chainage_km'];
		if ($chainageKm < 0 || (string)$chainageKm !== trim((string)$input['chainage_km']) && !preg_match('/^\d+$/', trim((string)$input['chainage_km']))) {
			throw new InvalidArgumentException('Chainage (km) must be a non-negative integer.');
		}

		if (!isset($input['chainage_m']) || $input['chainage_m'] === '' || !is_numeric($input['chainage_m'])) {
			throw new InvalidArgumentException('Chainage (m) must be an integer between 0 and 999.');
		}
		$chainageM = (int)$input['chainage_m'];
		if ($chainageM < 0 || $chainageM > 999 || !preg_match('/^\d{1,3}$/', trim((string)$input['chainage_m']))) {
			throw new InvalidArgumentException('Chainage (m) must be an integer between 0 and 999.');
		}
		$chainageFormatted = sprintf('%d+%03d', $chainageKm, $chainageM);

		$structureType = trim((string)($input['structure_type'] ?? ''));
		$allowedTypes = $this->catalogService->getAllowedValues('structure_type');
		if (empty($allowedTypes)) {
			$allowedTypes = ['Bridge', 'Culvert', 'Others'];
		}
		if (!in_array($structureType, $allowedTypes, true)) {
			throw new InvalidArgumentException('Structure Type must be one of: ' . implode(', ', $allowedTypes));
		}

		// Optional phase_number (1..5)
		$phaseNumber = null;
		if (isset($input['phase_number']) && $input['phase_number'] !== '' && $input['phase_number'] !== null) {
			$phaseInt = (int)$input['phase_number'];
			if (!in_array($phaseInt, [1, 2, 3, 4, 5], true)) {
				throw new InvalidArgumentException('Phase must be between 1 and 5.');
			}
			$phaseNumber = $phaseInt;
		}

		// Optional metadata fields
		$gpsEasting = $this->sanitizeOptionalCoordinate($input['gps_easting'] ?? null, 'GPS Easting');
		$gpsNorthing = $this->sanitizeOptionalCoordinate($input['gps_northing'] ?? null, 'GPS Northing');

		$entryYear = null;
		if (isset($input['entry_year']) && $input['entry_year'] !== '' && $input['entry_year'] !== null) {
			if (!is_numeric($input['entry_year'])) {
				throw new InvalidArgumentException('Year must be a 4-digit integer between 1950 and 2100.');
			}
			$yearInt = (int)$input['entry_year'];
			if ($yearInt < 1950 || $yearInt > 2100) {
				throw new InvalidArgumentException('Year must be between 1950 and 2100.');
			}
			$entryYear = $yearInt;
		}

		$drawingNo = $this->sanitizeOptionalText($input['drawing_no'] ?? null, 'Drawing No.', 120);
		$noteNo = $this->sanitizeOptionalText($input['note_no'] ?? null, 'Note No.', 120);
		$structName = $this->sanitizeOptionalText($input['struct_name'] ?? null, 'Name of the Structure', 120);

		return [
			'work_mode' => $workMode,
			'project_name' => $projectName,
			'package_no' => $packageNo,
			'road_zone' => $roadZone,
			'road_circle' => $roadCircle,
			'road_division' => $roadDivision,
			'road_class' => $roadClass,
			'road_number' => $roadNumberClean,
			'road_code' => $roadCode,
			'chainage_km' => $chainageKm,
			'chainage_m' => $chainageM,
			'chainage' => $chainageFormatted,
			'structure_type' => $structureType,
			'phase_number' => $phaseNumber,
			'gps_easting' => $gpsEasting,
			'gps_northing' => $gpsNorthing,
			'entry_year' => $entryYear,
			'drawing_no' => $drawingNo,
			'note_no' => $noteNo,
			'struct_name' => $structName,
		];
	}

	/**
	 * Build the relative path segments up to {Chainage}/{Type} (without leading slash or Phase).
	 *
	 * @param array<string, mixed> $validated
	 * @return string[]
	 */
	public function buildBaseSegments(array $validated): array {
		$segments = [];
		if ($validated['work_mode'] === 'project') {
			$segments[] = (string)$validated['project_name'];
			$segments[] = (string)$validated['package_no'];
		}
		$segments[] = (string)$validated['road_zone'];
		$segments[] = (string)$validated['road_circle'];
		$segments[] = (string)$validated['road_division'];
		$segments[] = (string)$validated['road_code'];
		$segments[] = (string)$validated['chainage'];
		$segments[] = (string)$validated['structure_type'];
		return $segments;
	}

	/**
	 * Step 1 of provisioning: check whether {Parent}/{Chainage}/{Type} already exists
	 * and inspect existing Phase 1..3 subfolders.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function checkExists(string $userId, array $input): array {
		$validated = $this->validatePayload($input);
		$targetRoot = $this->resolveTargetRoot(
			$userId,
			isset($input['current_path']) ? (string)$input['current_path'] : null,
			isset($input['archive_root']) ? (string)$input['archive_root'] : null,
		);

		$baseSegments = $this->buildBaseSegments($validated);
		$baseRelPath = implode('/', $baseSegments);
		$fullBasePath = trim($targetRoot['mountPath'], '/') . '/' . $baseRelPath;

		$userFolder = $this->rootFolder->getUserFolder($userId);
		$exists = false;
		$existingPhases = [];

		try {
			$node = $userFolder->get($fullBasePath);
			if ($node instanceof Folder) {
				$exists = true;
				foreach ([1, 2, 3, 4, 5] as $phase) {
					if ($node->nodeExists('Phase ' . $phase)) {
						$existingPhases[] = $phase;
					}
				}
			}
		} catch (NotFoundException) {
			$exists = false;
		}

		$availablePhases = array_values(array_diff([1, 2, 3, 4, 5], $existingPhases));

		return [
			'exists' => $exists,
			'archive_root' => $targetRoot['canonical'],
			'mount_path' => $targetRoot['mountPath'],
			'relative_path' => $baseRelPath,
			'full_path' => '/' . $fullBasePath,
			'existing_phases' => $existingPhases,
			'available_phases' => $availablePhases,
			'next_available_phase' => $availablePhases[0] ?? null,
			'preview' => [
				'road_code' => $validated['road_code'],
				'chainage' => $validated['chainage'],
				'structure_type' => $validated['structure_type'],
			],
		];
	}

	/**
	 * Step 2 of provisioning: create or append to the target folder, ensure mandatory leaf
	 * folders exist, stream uploaded files, write metadata.json, and upsert the DB record.
	 *
	 * @param array<string, mixed> $input
	 * @param array<int, array{name: string, tmp_name: string, error: int, size: int}> $uploadedFiles
	 * @return array<string, mixed>
	 */
	public function commit(string $userId, array $input, array $uploadedFiles = []): array {
		$validated = $this->validatePayload($input);
		$targetRoot = $this->resolveTargetRoot(
			$userId,
			isset($input['current_path']) ? (string)$input['current_path'] : null,
			isset($input['archive_root']) ? (string)$input['archive_root'] : null,
		);

		$resolution = strtolower(trim((string)($input['resolution'] ?? 'create')));
		if (!in_array($resolution, ['create', 'new_phase', 'append'], true)) {
			throw new InvalidArgumentException('Invalid resolution mode. Allowed: create, new_phase, append.');
		}

		$phaseNumber = $validated['phase_number'];
		if ($resolution === 'new_phase') {
			if ($phaseNumber === null) {
				throw new InvalidArgumentException('A Phase number (1 to 5) must be selected when creating a new phase.');
			}
		}

		// Legacy upload target folder selection (used by OCS API or single-bucket uploads)
		$allowedTargets = array_merge(array_values(self::DOCUMENT_FOLDERS), [self::LEAF_ATTACHMENTS]);
		$uploadTargetLeaf = trim((string)($input['upload_target'] ?? self::FOLDER_SCANNED_DRAWINGS));
		if (!in_array($uploadTargetLeaf, $allowedTargets, true)) {
			$uploadTargetLeaf = self::FOLDER_SCANNED_DRAWINGS;
		}
		$uploadSubfolders = $this->parseCommaSeparatedSubfolders($input['upload_subfolder'] ?? null);

		// Parse per-category comma-separated subfolders (subfolder_scanned_drawings, subfolder_cad, etc.)
		/** @var array<string, string[]> $categorySubfolders */
		$categorySubfolders = [];
		foreach (self::DOCUMENT_FOLDERS as $key => $folderName) {
			$categorySubfolders[$folderName] = $this->parseCommaSeparatedSubfolders($input['subfolder_' . $key] ?? null);
		}

		$segments = $this->buildBaseSegments($validated);
		if ($phaseNumber !== null) {
			$segments[] = 'Phase ' . $phaseNumber;
		}

		$relativePath = implode('/', $segments);
		$mountPathTrimmed = trim($targetRoot['mountPath'], '/');
		$fullPath = $mountPathTrimmed . '/' . $relativePath;

		$savedFiles = [];
		$destinationFolder = null;
		/** @var array<string, Folder> $docFolders */
		$docFolders = [];

		$this->guardContext->runBypassed(function () use (
			$userId,
			$mountPathTrimmed,
			$segments,
			$resolution,
			$phaseNumber,
			$uploadTargetLeaf,
			$uploadSubfolders,
			$categorySubfolders,
			$uploadedFiles,
			$validated,
			$targetRoot,
			$relativePath,
			&$savedFiles,
			&$destinationFolder,
			&$docFolders
		): void {
			$userFolder = $this->rootFolder->getUserFolder($userId);

			// Ensure the root mount folder exists (and executive sub-root if applicable)
			$rootSegments = array_values(array_filter(explode('/', $mountPathTrimmed), static fn (string $s): bool => $s !== ''));
			$currentFolder = $userFolder;
			foreach ($rootSegments as $rSeg) {
				$currentFolder = $this->ensureFolder($currentFolder, $rSeg);
			}

			// Walk/create all taxonomy segments
			$segCount = count($segments);
			foreach ($segments as $idx => $seg) {
				$isLast = ($idx === $segCount - 1);
				if ($isLast && $resolution === 'new_phase' && $currentFolder->nodeExists($seg)) {
					throw new InvalidArgumentException(
						sprintf('Phase %d already exists at this Chainage and Structure Type.', (int)$phaseNumber)
					);
				}
				$currentFolder = $this->ensureFolder($currentFolder, $seg);
			}

			$destinationFolder = $currentFolder;

			// Always ensure all 5 standard document folders exist + any comma-separated subfolders
			foreach (self::DOCUMENT_FOLDERS as $key => $folderName) {
				$docFolders[$folderName] = $this->ensureFolder($destinationFolder, $folderName);
				foreach ($categorySubfolders[$folderName] ?? [] as $subName) {
					$this->ensureFolder($docFolders[$folderName], $subName);
				}
			}

			// Ensure legacy upload_subfolder(s) if provided for the legacy upload target
			if (!empty($uploadSubfolders)) {
				if (!isset($docFolders[$uploadTargetLeaf])) {
					$docFolders[$uploadTargetLeaf] = $this->ensureFolder($destinationFolder, $uploadTargetLeaf);
				}
				foreach ($uploadSubfolders as $subName) {
					$this->ensureFolder($docFolders[$uploadTargetLeaf], $subName);
				}
			}

			// Stream uploaded files into their respective document folders (+ first subfolder if specified)
			if (!empty($uploadedFiles)) {
				foreach ($uploadedFiles as $fileInfo) {
					$targetName = isset($fileInfo['target_folder']) && is_string($fileInfo['target_folder']) && $fileInfo['target_folder'] !== ''
						? $fileInfo['target_folder']
						: $uploadTargetLeaf;

					if (!isset($docFolders[$targetName])) {
						$docFolders[$targetName] = $this->ensureFolder($destinationFolder, $targetName);
					}
					$baseFolder = $docFolders[$targetName];
					$targetUploadFolder = $baseFolder;
					$folderLabel = $targetName;

					$fileSubs = isset($fileInfo['subfolder']) && is_string($fileInfo['subfolder']) && trim($fileInfo['subfolder']) !== ''
						? $this->parseCommaSeparatedSubfolders($fileInfo['subfolder'])
						: ($categorySubfolders[$targetName] ?? $uploadSubfolders);

					if (!empty($fileSubs)) {
						$primarySub = $fileSubs[0];
						$targetUploadFolder = $this->ensureFolder($baseFolder, $primarySub);
						$folderLabel = $targetName . '/' . $primarySub;
					}

					$saved = $this->streamUploadedFile($targetUploadFolder, $fileInfo);
					$saved['folder'] = $folderLabel;
					$savedFiles[] = $saved;
				}
			}

			// Write or update metadata.json inside destination folder
			$this->writeMetadataJson(
				$destinationFolder,
				$validated,
				$targetRoot['canonical'],
				$relativePath,
				$resolution,
				$userId,
				$savedFiles
			);
		});

		if (!$destinationFolder instanceof Folder) {
			throw new RuntimeException('Failed to resolve destination archive folder.');
		}

		$now = time();
		$pathHash = hash('sha256', $targetRoot['canonical'] . ':' . $relativePath);

		$entry = new ArchiveEntry();
		$entry->setArchiveRoot($targetRoot['canonical']);
		$entry->setRelativePath($relativePath);
		$entry->setPathHash($pathHash);
		$entry->setFileId($destinationFolder->getId());
		$entry->setWorkMode((string)$validated['work_mode']);
		$entry->setProjectName($validated['project_name']);
		$entry->setPackageNo($validated['package_no']);
		$entry->setRoadZone((string)$validated['road_zone']);
		$entry->setRoadCircle((string)$validated['road_circle']);
		$entry->setRoadDivision((string)$validated['road_division']);
		$entry->setRoadClass((string)$validated['road_class']);
		$entry->setRoadNumber((string)$validated['road_number']);
		$entry->setChainageKm((int)$validated['chainage_km']);
		$entry->setChainageM((int)$validated['chainage_m']);
		$entry->setStructureType((string)$validated['structure_type']);
		$entry->setPhaseNumber($phaseNumber);
		$entry->setGpsEasting($validated['gps_easting']);
		$entry->setGpsNorthing($validated['gps_northing']);
		$entry->setEntryYear($validated['entry_year']);
		$entry->setDrawingNo($validated['drawing_no']);
		$entry->setNoteNo($validated['note_no']);
		$entry->setStructName($validated['struct_name']);
		$entry->setCreatedBy($userId);
		$entry->setCreatedAt($now);
		$entry->setUpdatedAt($now);

		$savedEntry = $this->entryMapper->upsert($entry);

		$folderUrl = $this->buildFilesUrl($destinationFolder->getId(), '/' . $fullPath);
		$documentFolderUrls = [];
		foreach (self::DOCUMENT_FOLDERS as $key => $folderName) {
			$fNode = $docFolders[$folderName] ?? null;
			$documentFolderUrls[$key] = $fNode instanceof Folder
				? $this->buildFilesUrl($fNode->getId(), '/' . $fullPath . '/' . $folderName)
				: $this->buildFilesUrl(null, '/' . $fullPath . '/' . $folderName);
		}

		return [
			'status' => 'ok',
			'resolution' => $resolution,
			'file_id' => $destinationFolder->getId(),
			'archive_root' => $targetRoot['canonical'],
			'relative_path' => $relativePath,
			'full_path' => '/' . $fullPath,
			'folder_url' => $folderUrl,
			'document_folder_urls' => $documentFolderUrls,
			'correspondence_url' => $documentFolderUrls['correspondence'] ?? null,
			'uploaded_files' => $savedFiles,
			'entry' => $savedEntry->jsonSerialize(),
		];
	}

	/**
	 * RBAC-scoped search with live Nextcloud fileId & URL resolution per logged-in user's mount view.
	 *
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>
	 */
	public function search(string $userId, array $filters, int $page = 1, int $limit = 50): array {
		$ctx = $this->getUserMountContext($userId);
		$result = $this->entryMapper->search($filters, $ctx['allowedRoots'], $page, $limit);
		$userFolder = $this->rootFolder->getUserFolder($userId);

		$enriched = [];
		foreach ($result['items'] as $entry) {
			$enriched[] = $this->enrichEntryWithLiveUrls($entry, $userFolder, $ctx['mountMap']);
		}

		return [
			'items' => $enriched,
			'total' => $result['total'],
			'page' => $result['page'],
			'limit' => $result['limit'],
			'total_pages' => (int)ceil($result['total'] / max(1, $result['limit'])),
			'allowed_roots' => $ctx['rootOptions'],
			'has_executive_mount' => $ctx['hasExecutiveMount'],
		];
	}

	/**
	 * Fetch all RBAC-filtered entries for CSV export.
	 *
	 * @param array<string, mixed> $filters
	 * @return ArchiveEntry[]
	 */
	public function getEntriesForExport(string $userId, array $filters): array {
		$ctx = $this->getUserMountContext($userId);
		return $this->entryMapper->searchAllForExport($filters, $ctx['allowedRoots']);
	}

	/**
	 * Scan all archive roots accessible to the logged-in user, indexing any folder that
	 * contains metadata.json or mandatory leaf folders (Official Correspondence / Attachment Documents).
	 *
	 * @return array{scanned_folders: int, indexed: int, roots: string[]}
	 */
	public function syncUserArchives(string $userId): array {
		$ctx = $this->getUserMountContext($userId);
		$userFolder = $this->rootFolder->getUserFolder($userId);

		$scanned = 0;
		$indexed = 0;

		foreach ($ctx['mountMap'] as $canonical => $mountPath) {
			$lookupPath = ltrim($mountPath, '/');
			try {
				$rootNode = $userFolder->get($lookupPath);
				if ($rootNode instanceof Folder) {
					$this->scanFolderForEntries($rootNode, $canonical, '', $userId, $scanned, $indexed, 0);
				}
			} catch (NotFoundException) {
				continue;
			}
		}

		return [
			'status' => 'ok',
			'scanned_folders' => $scanned,
			'indexed' => $indexed,
			'roots' => array_keys($ctx['mountMap']),
		];
	}

	private function scanFolderForEntries(
		Folder $folder,
		string $canonicalRoot,
		string $relPath,
		string $userId,
		int &$scanned,
		int &$indexed,
		int $depth,
	): void {
		if ($depth > 11) {
			return;
		}
		$scanned++;

		$hasMeta = $folder->nodeExists(self::METADATA_FILENAME);
		$knownDocFolders = array_merge(array_values(self::DOCUMENT_FOLDERS), [self::LEAF_ATTACHMENTS]);
		$hasDocFolders = false;
		foreach ($knownDocFolders as $docFolderName) {
			if ($folder->nodeExists($docFolderName)) {
				$hasDocFolders = true;
				break;
			}
		}

		if ($relPath !== '' && ($hasMeta || $hasDocFolders)) {
			$meta = null;
			if ($hasMeta) {
				try {
					$metaNode = $folder->get(self::METADATA_FILENAME);
					if ($metaNode instanceof File) {
						$decoded = json_decode($metaNode->getContent(), true);
						if (is_array($decoded)) {
							$meta = $decoded;
						}
					}
				} catch (\Throwable) {
					$meta = null;
				}
			}

			$entry = $this->buildEntryFromDisk($folder, $canonicalRoot, $relPath, $meta, $userId);
			if ($entry !== null) {
				$this->entryMapper->upsert($entry);
				$indexed++;
			}
			// Do not recurse inside Official Correspondence / Attachment Documents,
			// but DO check if Phase 1..3 subfolders exist alongside a base folder.
		}

		try {
			$children = $folder->getDirectoryListing();
		} catch (\Throwable) {
			return;
		}

		foreach ($children as $child) {
			if (!($child instanceof Folder)) {
				continue;
			}
			$name = $child->getName();
			if (in_array($name, $knownDocFolders, true) || str_starts_with($name, '.')) {
				continue;
			}
			$childRel = $relPath === '' ? $name : ($relPath . '/' . $name);
			$this->scanFolderForEntries($child, $canonicalRoot, $childRel, $userId, $scanned, $indexed, $depth + 1);
		}
	}

	/**
	 * Build an ArchiveEntry from metadata.json (preferred) or inferred from folder path segments.
	 *
	 * @param array<string, mixed>|null $meta
	 */
	private function buildEntryFromDisk(
		Folder $folder,
		string $canonicalRoot,
		string $relPath,
		?array $meta,
		string $fallbackUserId,
	): ?ArchiveEntry {
		$now = time();
		$mtime = $folder->getMTime() > 0 ? $folder->getMTime() : $now;

		if (is_array($meta) && isset($meta['road_zone'], $meta['road_circle'], $meta['road_division'], $meta['road_class'], $meta['road_number'], $meta['structure_type'])) {
			$workMode = strtolower((string)($meta['work_mode'] ?? 'zonal'));
			if (!in_array($workMode, ['zonal', 'project'], true)) {
				$workMode = 'zonal';
			}
			$roadClass = strtoupper((string)$meta['road_class']);
			$roadNumber = $this->stripRoadClassPrefix($roadClass, (string)$meta['road_number']);

			$entry = new ArchiveEntry();
			$entry->setArchiveRoot($canonicalRoot);
			$entry->setRelativePath($relPath);
			$entry->setPathHash(hash('sha256', $canonicalRoot . ':' . $relPath));
			$entry->setFileId($folder->getId());
			$entry->setWorkMode($workMode);
			$entry->setProjectName(isset($meta['project_name']) && $meta['project_name'] !== '' ? (string)$meta['project_name'] : null);
			$entry->setPackageNo(isset($meta['package_no']) && $meta['package_no'] !== '' ? (string)$meta['package_no'] : null);
			$entry->setRoadZone((string)$meta['road_zone']);
			$entry->setRoadCircle((string)$meta['road_circle']);
			$entry->setRoadDivision((string)$meta['road_division']);
			$entry->setRoadClass($roadClass);
			$entry->setRoadNumber($roadNumber);
			$entry->setChainageKm((int)($meta['chainage_km'] ?? 0));
			$entry->setChainageM((int)($meta['chainage_m'] ?? 0));
			$entry->setStructureType((string)$meta['structure_type']);
			$entry->setPhaseNumber(isset($meta['phase_number']) && $meta['phase_number'] !== '' && $meta['phase_number'] !== null ? (int)$meta['phase_number'] : null);
			$entry->setGpsEasting(isset($meta['gps_easting']) && $meta['gps_easting'] !== '' ? (string)$meta['gps_easting'] : null);
			$entry->setGpsNorthing(isset($meta['gps_northing']) && $meta['gps_northing'] !== '' ? (string)$meta['gps_northing'] : null);
			$entry->setEntryYear(isset($meta['entry_year']) && $meta['entry_year'] !== '' && $meta['entry_year'] !== null ? (int)$meta['entry_year'] : null);
			$entry->setDrawingNo(isset($meta['drawing_no']) && $meta['drawing_no'] !== '' ? (string)$meta['drawing_no'] : null);
			$entry->setNoteNo(isset($meta['note_no']) && $meta['note_no'] !== '' ? (string)$meta['note_no'] : null);
			$entry->setStructName(isset($meta['struct_name']) && $meta['struct_name'] !== '' ? (string)$meta['struct_name'] : null);
			$entry->setCreatedBy((string)($meta['created_by'] ?? $fallbackUserId));
			$entry->setCreatedAt($mtime);
			$entry->setUpdatedAt($mtime);
			return $entry;
		}

		// Fallback: infer taxonomy from path segments (Zonal = 6 or 7 segments, Project = 8 or 9 segments)
		$parts = explode('/', $relPath);
		$phaseNumber = null;
		if (count($parts) >= 7 && preg_match('/^Phase\s+([1-5])$/i', end($parts), $m) === 1) {
			$phaseNumber = (int)$m[1];
			array_pop($parts);
		}

		$workMode = null;
		$projectName = null;
		$packageNo = null;
		if (count($parts) === 6) {
			$workMode = 'zonal';
			[$zone, $circle, $division, $roadCode, $chainageStr, $structureType] = $parts;
		} elseif (count($parts) === 8) {
			$workMode = 'project';
			[$projectName, $packageNo, $zone, $circle, $division, $roadCode, $chainageStr, $structureType] = $parts;
		} else {
			return null;
		}

		if (preg_match('/^([A-Za-z]+)-(.+)$/', $roadCode, $rm) !== 1) {
			return null;
		}
		if (preg_match('/^(\d+)\+(\d{1,3})$/', $chainageStr, $cm) !== 1) {
			return null;
		}

		$entry = new ArchiveEntry();
		$entry->setArchiveRoot($canonicalRoot);
		$entry->setRelativePath($relPath);
		$entry->setPathHash(hash('sha256', $canonicalRoot . ':' . $relPath));
		$entry->setFileId($folder->getId());
		$entry->setWorkMode($workMode);
		$entry->setProjectName($projectName);
		$entry->setPackageNo($packageNo);
		$entry->setRoadZone($zone);
		$entry->setRoadCircle($circle);
		$entry->setRoadDivision($division);
		$entry->setRoadClass(strtoupper($rm[1]));
		$entry->setRoadNumber($rm[2]);
		$entry->setChainageKm((int)$cm[1]);
		$entry->setChainageM((int)$cm[2]);
		$entry->setStructureType($structureType);
		$entry->setPhaseNumber($phaseNumber);
		$entry->setCreatedBy($fallbackUserId);
		$entry->setCreatedAt($mtime);
		$entry->setUpdatedAt($mtime);
		return $entry;
	}

	/**
	 * Resolve live fileId and Nextcloud Files URLs for the logged-in user's mount view.
	 *
	 * @param array<string, string> $mountMap
	 * @return array<string, mixed>
	 */
	private function enrichEntryWithLiveUrls(ArchiveEntry $entry, Folder $userFolder, array $mountMap): array {
		$data = $entry->jsonSerialize();
		$root = $entry->getArchiveRoot();
		$mountPath = $mountMap[$root] ?? null;

		$liveFileId = null;
		$docFolderIds = [];
		$fullPath = null;

		if ($mountPath !== null) {
			$fullPath = '/' . trim($mountPath, '/') . '/' . ltrim($entry->getRelativePath(), '/');
			$lookupPath = ltrim($fullPath, '/');
			try {
				$node = $userFolder->get($lookupPath);
				if ($node instanceof Folder) {
					$liveFileId = $node->getId();
					foreach (self::DOCUMENT_FOLDERS as $key => $folderName) {
						try {
							$sub = $node->get($folderName);
							$docFolderIds[$key] = $sub->getId();
						} catch (NotFoundException) {
						}
					}
					try {
						$legacyAtt = $node->get(self::LEAF_ATTACHMENTS);
						$docFolderIds['legacy_attachments'] = $legacyAtt->getId();
					} catch (NotFoundException) {
					}
				}
			} catch (NotFoundException) {
				// Folder may have been moved or external storage not scanned yet; fallback to ?dir= URL
			}
		}

		$data['live_file_id'] = $liveFileId;
		$data['full_path'] = $fullPath;
		$data['folder_url'] = $fullPath !== null ? $this->buildFilesUrl($liveFileId, $fullPath) : null;

		$documentFolderUrls = [];
		if ($fullPath !== null) {
			foreach (self::DOCUMENT_FOLDERS as $key => $folderName) {
				if (isset($docFolderIds[$key])) {
					$documentFolderUrls[$key] = $this->buildFilesUrl($docFolderIds[$key], $fullPath . '/' . $folderName);
				}
			}
		}
		$data['document_folder_urls'] = $documentFolderUrls;
		$data['correspondence_url'] = $documentFolderUrls['correspondence']
			?? ($fullPath !== null ? $this->buildFilesUrl(null, $fullPath . '/' . self::FOLDER_CORRESPONDENCE) : null);
		$data['attachments_url'] = isset($docFolderIds['legacy_attachments']) && $fullPath !== null
			? $this->buildFilesUrl($docFolderIds['legacy_attachments'], $fullPath . '/' . self::LEAF_ATTACHMENTS)
			: ($documentFolderUrls['scanned_drawings'] ?? null);

		return $data;
	}

	private function buildFilesUrl(?int $fileId, string $dirPath): string {
		$filesAppBase = rtrim($this->urlGenerator->linkToRouteAbsolute('files.view.index'), '/');
		$filesViewBase = str_ends_with($filesAppBase, '/files/files')
			? $filesAppBase
			: ($filesAppBase . '/files');

		$normalizedDir = '/' . ltrim($dirPath, '/');
		$encodedDir = rawurlencode($normalizedDir);

		if ($fileId !== null && $fileId > 0) {
			return $filesViewBase . '/' . $fileId . '?dir=' . $encodedDir;
		}
		return $filesViewBase . '?dir=' . $encodedDir;
	}

	private function ensureFolder(Folder $parent, string $name): Folder {
		try {
			$existing = $parent->get($name);
			if ($existing instanceof Folder) {
				return $existing;
			}
			throw new RuntimeException('A non-folder node already exists with the name: ' . $name);
		} catch (NotFoundException) {
			return $parent->newFolder($name);
		}
	}

	/**
	 * Stream an uploaded file using PHP streams (fopen + stream_copy_to_stream) so large
	 * CAD/DWG/FEM files never exhaust PHP memory. Appends a UTC timestamp suffix on collision.
	 *
	 * @param array{name: string, tmp_name: string, error: int, size: int} $fileInfo
	 * @return array{original_name: string, saved_name: string, size: int}
	 */
	private function streamUploadedFile(Folder $targetFolder, array $fileInfo): array {
		if (($fileInfo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			throw new RuntimeException('File upload failed with error code: ' . (int)($fileInfo['error'] ?? -1));
		}

		$tmpName = (string)($fileInfo['tmp_name'] ?? '');
		if ($tmpName === '' || !is_readable($tmpName)) {
			throw new RuntimeException('Uploaded temporary file is not readable.');
		}

		$originalName = basename((string)($fileInfo['name'] ?? 'upload.bin'));
		$sanitizedName = $this->sanitizeFilename($originalName);
		$finalName = $this->resolveUniqueFilename($targetFolder, $sanitizedName);

		$fileNode = $targetFolder->newFile($finalName);
		$inStream = fopen($tmpName, 'rb');
		if ($inStream === false) {
			throw new RuntimeException('Unable to open uploaded file stream for reading.');
		}

		$outStream = null;
		try {
			$outStream = $fileNode->fopen('wb');
			if ($outStream === false) {
				throw new RuntimeException('Unable to open destination file stream for writing.');
			}
			$bytes = stream_copy_to_stream($inStream, $outStream);
			if ($bytes === false) {
				throw new RuntimeException('Failed streaming uploaded file to archive storage.');
			}
		} finally {
			if (is_resource($inStream)) {
				fclose($inStream);
			}
			if (is_resource($outStream)) {
				fclose($outStream);
			}
		}

		return [
			'original_name' => $originalName,
			'saved_name' => $finalName,
			'size' => (int)($fileInfo['size'] ?? 0),
		];
	}

	private function resolveUniqueFilename(Folder $folder, string $filename): string {
		if (!$folder->nodeExists($filename)) {
			return $filename;
		}

		$dotPos = strrpos($filename, '.');
		$suffix = '_' . gmdate('Ymd\THis\Z');
		if ($dotPos !== false && $dotPos > 0) {
			$base = substr($filename, 0, $dotPos);
			$ext = substr($filename, $dotPos);
			$candidate = $base . $suffix . $ext;
		} else {
			$candidate = $filename . $suffix;
		}

		$counter = 1;
		while ($folder->nodeExists($candidate)) {
			if ($dotPos !== false && $dotPos > 0) {
				$candidate = substr($filename, 0, $dotPos) . $suffix . '_' . $counter . substr($filename, $dotPos);
			} else {
				$candidate = $filename . $suffix . '_' . $counter;
			}
			$counter++;
		}

		return $candidate;
	}

	/**
	 * Write or merge formatted metadata.json inside the destination folder.
	 *
	 * @param array<string, mixed> $validated
	 * @param array<int, array{original_name: string, saved_name: string, size: int}> $savedFiles
	 */
	private function writeMetadataJson(
		Folder $destinationFolder,
		array $validated,
		string $canonicalRoot,
		string $relativePath,
		string $resolution,
		string $userId,
		array $savedFiles,
	): void {
		$existingData = [];
		try {
			$metaNode = $destinationFolder->get(self::METADATA_FILENAME);
			if ($metaNode instanceof File) {
				$raw = $metaNode->getContent();
				$decoded = json_decode($raw, true);
				if (is_array($decoded)) {
					$existingData = $decoded;
				}
			}
		} catch (NotFoundException) {
			// Fresh metadata.json
		}

		$nowIso = gmdate('Y-m-d\TH:i:s\Z');
		$history = isset($existingData['history']) && is_array($existingData['history'])
			? $existingData['history']
			: [];

		$history[] = [
			'action' => $resolution,
			'user' => $userId,
			'timestamp_utc' => $nowIso,
			'uploaded_files' => array_map(
				static fn (array $f): string => isset($f['folder']) && $f['folder'] !== ''
					? ($f['folder'] . '/' . $f['saved_name'])
					: $f['saved_name'],
				$savedFiles
			),
		];

		$payload = [
			'schema_version' => '1.0',
			'archive_root' => $canonicalRoot,
			'relative_path' => $relativePath,
			'work_mode' => $validated['work_mode'],
			'project_name' => $validated['project_name'],
			'package_no' => $validated['package_no'],
			'road_zone' => $validated['road_zone'],
			'road_circle' => $validated['road_circle'],
			'road_division' => $validated['road_division'],
			'road_class' => $validated['road_class'],
			'road_number' => $validated['road_number'],
			'road_code' => $validated['road_code'],
			'chainage_km' => $validated['chainage_km'],
			'chainage_m' => $validated['chainage_m'],
			'chainage' => $validated['chainage'],
			'structure_type' => $validated['structure_type'],
			'phase_number' => $validated['phase_number'],
			'gps_easting' => $validated['gps_easting'] ?? ($existingData['gps_easting'] ?? null),
			'gps_northing' => $validated['gps_northing'] ?? ($existingData['gps_northing'] ?? null),
			'entry_year' => $validated['entry_year'] ?? ($existingData['entry_year'] ?? null),
			'drawing_no' => $validated['drawing_no'] ?? ($existingData['drawing_no'] ?? null),
			'note_no' => $validated['note_no'] ?? ($existingData['note_no'] ?? null),
			'struct_name' => $validated['struct_name'] ?? ($existingData['struct_name'] ?? null),
			'created_by' => $existingData['created_by'] ?? $userId,
			'created_at_utc' => $existingData['created_at_utc'] ?? $nowIso,
			'updated_by' => $userId,
			'updated_at_utc' => $nowIso,
			'history' => $history,
		];

		$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

		try {
			$metaNode = $destinationFolder->get(self::METADATA_FILENAME);
			if ($metaNode instanceof File) {
				$metaNode->putContent($json);
				return;
			}
		} catch (NotFoundException) {
			$destinationFolder->newFile(self::METADATA_FILENAME, $json);
		}
	}

	/**
	 * Parse a comma-separated list of optional subfolder names, sanitizing and deduplicating each entry.
	 *
	 * @return string[]
	 */
	private function parseCommaSeparatedSubfolders(mixed $raw): array {
		if (!is_string($raw) || trim($raw) === '') {
			return [];
		}
		$parts = explode(',', $raw);
		$result = [];
		$seen = [];
		foreach ($parts as $part) {
			$trimmed = trim($part);
			if ($trimmed === '') {
				continue;
			}
			$clean = $this->sanitizeSegment($trimmed, 'Subfolder', 100, true);
			$key = mb_strtolower($clean);
			if (!isset($seen[$key])) {
				$seen[$key] = true;
				$result[] = $clean;
			}
		}
		return $result;
	}

	private function sanitizeSegment(string $value, string $fieldName, int $maxLength, bool $required): string {
		$cleaned = preg_replace('/\s+/u', ' ', trim($value)) ?? '';
		if ($cleaned === '') {
			if ($required) {
				throw new InvalidArgumentException($fieldName . ' is required.');
			}
			return '';
		}
		if ($cleaned === '.' || $cleaned === '..') {
			throw new InvalidArgumentException($fieldName . ' cannot be "." or "..".');
		}
		if (preg_match('/[\/\\\\:*?"<>|\x00-\x1F\x7F]/u', $cleaned) === 1) {
			throw new InvalidArgumentException(
				$fieldName . ' contains prohibited characters (/ \\ : * ? " < > | or control characters).'
			);
		}
		if (mb_strlen($cleaned) > $maxLength) {
			throw new InvalidArgumentException($fieldName . ' exceeds ' . $maxLength . ' characters.');
		}
		return $cleaned;
	}

	private function sanitizeFilename(string $filename): string {
		$cleaned = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F\x7F]+/u', '_', trim($filename)) ?? 'upload.bin';
		$cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? 'upload.bin';
		if ($cleaned === '' || $cleaned === '.' || $cleaned === '..') {
			return 'upload_' . gmdate('Ymd\THis\Z') . '.bin';
		}
		return mb_substr($cleaned, 0, 200);
	}

	private function sanitizeOptionalText(mixed $value, string $fieldName, int $maxLength): ?string {
		if ($value === null) {
			return null;
		}
		$cleaned = preg_replace('/\s+/u', ' ', trim((string)$value)) ?? '';
		if ($cleaned === '') {
			return null;
		}
		if (mb_strlen($cleaned) > $maxLength) {
			throw new InvalidArgumentException($fieldName . ' exceeds ' . $maxLength . ' characters.');
		}
		return $cleaned;
	}

	private function sanitizeOptionalCoordinate(mixed $value, string $fieldName): ?string {
		if ($value === null) {
			return null;
		}
		$cleaned = trim((string)$value);
		if ($cleaned === '') {
			return null;
		}
		if (!preg_match('/^-?\d+(\.\d+)?$/', $cleaned)) {
			throw new InvalidArgumentException($fieldName . ' must be a valid decimal number.');
		}
		return mb_substr($cleaned, 0, 40);
	}

	private function stripRoadClassPrefix(string $roadClass, string $roadNumber): string {
		$prefix = $roadClass . '-';
		if (stripos($roadNumber, $prefix) === 0) {
			$stripped = trim(substr($roadNumber, strlen($prefix)));
			return $stripped !== '' ? $stripped : $roadNumber;
		}
		return $roadNumber;
	}

	private function normalizeCanonicalRoot(string $raw): ?string {
		$upper = strtoupper(str_replace(['-', ' '], '_', trim($raw)));
		return match ($upper) {
			'BDD_1', 'BDD1', 'ARCHIVE_BDD_1' => 'BDD-1',
			'BDD_2', 'BDD2', 'ARCHIVE_BDD_2' => 'BDD-2',
			'BDD_3', 'BDD3', 'ARCHIVE_BDD_3' => 'BDD-3',
			'ACQFORM_DATA', 'ACQFORM' => 'acqform_data',
			default => null,
		};
	}
}
