<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method int|null getId()
 * @method void setId(int $id)
 * @method string getArchiveRoot()
 * @method void setArchiveRoot(string $archiveRoot)
 * @method string getRelativePath()
 * @method void setRelativePath(string $relativePath)
 * @method string getPathHash()
 * @method void setPathHash(string $pathHash)
 * @method int|null getFileId()
 * @method void setFileId(?int $fileId)
 * @method string getWorkMode()
 * @method void setWorkMode(string $workMode)
 * @method string|null getProjectName()
 * @method void setProjectName(?string $projectName)
 * @method string|null getPackageNo()
 * @method void setPackageNo(?string $packageNo)
 * @method string getRoadZone()
 * @method void setRoadZone(string $roadZone)
 * @method string getRoadCircle()
 * @method void setRoadCircle(string $roadCircle)
 * @method string getRoadDivision()
 * @method void setRoadDivision(string $roadDivision)
 * @method string getRoadClass()
 * @method void setRoadClass(string $roadClass)
 * @method string getRoadNumber()
 * @method void setRoadNumber(string $roadNumber)
 * @method int getChainageKm()
 * @method void setChainageKm(int $chainageKm)
 * @method int getChainageM()
 * @method void setChainageM(int $chainageM)
 * @method string getStructureType()
 * @method void setStructureType(string $structureType)
 * @method int|null getPhaseNumber()
 * @method void setPhaseNumber(?int $phaseNumber)
 * @method string|null getGpsEasting()
 * @method void setGpsEasting(?string $gpsEasting)
 * @method string|null getGpsNorthing()
 * @method void setGpsNorthing(?string $gpsNorthing)
 * @method int|null getEntryYear()
 * @method void setEntryYear(?int $entryYear)
 * @method string|null getDrawingNo()
 * @method void setDrawingNo(?string $drawingNo)
 * @method string|null getNoteNo()
 * @method void setNoteNo(?string $noteNo)
 * @method string|null getStructName()
 * @method void setStructName(?string $structName)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class ArchiveEntry extends Entity implements JsonSerializable {
	// Nextcloud Entity only marks a field dirty when the new value !== current value,
	// so every column property must default to null (never 'zonal', 'N', 'Bridge', or 0).
	protected ?string $archiveRoot = null;
	protected ?string $relativePath = null;
	protected ?string $pathHash = null;
	protected ?int $fileId = null;
	protected ?string $workMode = null;
	protected ?string $projectName = null;
	protected ?string $packageNo = null;
	protected ?string $roadZone = null;
	protected ?string $roadCircle = null;
	protected ?string $roadDivision = null;
	protected ?string $roadClass = null;
	protected ?string $roadNumber = null;
	protected ?int $chainageKm = null;
	protected ?int $chainageM = null;
	protected ?string $structureType = null;
	protected ?int $phaseNumber = null;
	protected ?string $gpsEasting = null;
	protected ?string $gpsNorthing = null;
	protected ?int $entryYear = null;
	protected ?string $drawingNo = null;
	protected ?string $noteNo = null;
	protected ?string $structName = null;
	protected ?string $createdBy = null;
	protected ?int $createdAt = null;
	protected ?int $updatedAt = null;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('fileId', 'integer');
		$this->addType('chainageKm', 'integer');
		$this->addType('chainageM', 'integer');
		$this->addType('phaseNumber', 'integer');
		$this->addType('entryYear', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	public function getFormattedChainage(): string {
		return sprintf('%d+%03d', (int)($this->chainageKm ?? 0), (int)($this->chainageM ?? 0));
	}

	public function getFormattedRoadCode(): string {
		$roadClass = (string)($this->roadClass ?? '');
		$num = trim((string)($this->roadNumber ?? ''));
		$prefix = $roadClass . '-';
		if ($roadClass !== '' && stripos($num, $prefix) === 0) {
			return $roadClass . '-' . substr($num, strlen($prefix));
		}
		return $roadClass . '-' . $num;
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'archive_root' => $this->archiveRoot,
			'relative_path' => $this->relativePath,
			'file_id' => $this->fileId,
			'work_mode' => $this->workMode,
			'project_name' => $this->projectName,
			'package_no' => $this->packageNo,
			'road_zone' => $this->roadZone,
			'road_circle' => $this->roadCircle,
			'road_division' => $this->roadDivision,
			'road_class' => $this->roadClass,
			'road_number' => $this->roadNumber,
			'road_code' => $this->getFormattedRoadCode(),
			'chainage_km' => $this->chainageKm,
			'chainage_m' => $this->chainageM,
			'chainage' => $this->getFormattedChainage(),
			'structure_type' => $this->structureType,
			'phase_number' => $this->phaseNumber,
			'gps_easting' => $this->gpsEasting,
			'gps_northing' => $this->gpsNorthing,
			'entry_year' => $this->entryYear,
			'drawing_no' => $this->drawingNo,
			'note_no' => $this->noteNo,
			'struct_name' => $this->structName,
			'created_by' => $this->createdBy,
			'created_at' => $this->createdAt,
			'updated_at' => $this->updatedAt,
		];
	}
}
