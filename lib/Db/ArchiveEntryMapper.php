<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<ArchiveEntry>
 */
class ArchiveEntryMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'rhd_archive_entries', ArchiveEntry::class);
	}

	public function findByPathHash(string $pathHash): ?ArchiveEntry {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('path_hash', $qb->createNamedParameter($pathHash)));

		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Upsert an archive entry keyed by its canonical (archive_root + relative_path) hash.
	 */
	public function upsert(ArchiveEntry $entry): ArchiveEntry {
		$existing = $this->findByPathHash($entry->getPathHash());
		if ($existing !== null) {
			$existing->setFileId($entry->getFileId());
			$existing->setWorkMode($entry->getWorkMode());
			$existing->setProjectName($entry->getProjectName());
			$existing->setPackageNo($entry->getPackageNo());
			$existing->setRoadZone($entry->getRoadZone());
			$existing->setRoadCircle($entry->getRoadCircle());
			$existing->setRoadDivision($entry->getRoadDivision());
			$existing->setRoadClass($entry->getRoadClass());
			$existing->setRoadNumber($entry->getRoadNumber());
			$existing->setChainageKm($entry->getChainageKm());
			$existing->setChainageM($entry->getChainageM());
			$existing->setStructureType($entry->getStructureType());
			$existing->setPhaseNumber($entry->getPhaseNumber());

			if ($entry->getGpsEasting() !== null && $entry->getGpsEasting() !== '') {
				$existing->setGpsEasting($entry->getGpsEasting());
			}
			if ($entry->getGpsNorthing() !== null && $entry->getGpsNorthing() !== '') {
				$existing->setGpsNorthing($entry->getGpsNorthing());
			}
			if ($entry->getEntryYear() !== null) {
				$existing->setEntryYear($entry->getEntryYear());
			}
			if ($entry->getDrawingNo() !== null && $entry->getDrawingNo() !== '') {
				$existing->setDrawingNo($entry->getDrawingNo());
			}
			if ($entry->getNoteNo() !== null && $entry->getNoteNo() !== '') {
				$existing->setNoteNo($entry->getNoteNo());
			}
			if ($entry->getStructName() !== null && $entry->getStructName() !== '') {
				$existing->setStructName($entry->getStructName());
			}
			$existing->setUpdatedAt($entry->getUpdatedAt());

			return $this->update($existing);
		}

		return $this->insert($entry);
	}

	/**
	 * Search archive entries strictly scoped to the allowed archive roots for the logged-in user.
	 *
	 * @param array<string, mixed> $filters
	 * @param string[] $allowedRoots
	 * @return array{items: ArchiveEntry[], total: int, page: int, limit: int}
	 */
	public function search(array $filters, array $allowedRoots, int $page = 1, int $limit = 50): array {
		if (empty($allowedRoots)) {
			return [
				'items' => [],
				'total' => 0,
				'page' => $page,
				'limit' => $limit,
			];
		}

		$page = max(1, $page);
		$limit = max(1, min(500, $limit));
		$offset = ($page - 1) * $limit;

		// Count query
		$countQb = $this->db->getQueryBuilder();
		$countQb->select($countQb->func()->count('*', 'cnt'))
			->from($this->getTableName());
		$this->applyFilters($countQb, $filters, $allowedRoots);
		$countResult = $countQb->executeQuery();
		$total = (int)($countResult->fetchOne() ?: 0);
		$countResult->closeCursor();

		if ($total === 0) {
			return [
				'items' => [],
				'total' => 0,
				'page' => $page,
				'limit' => $limit,
			];
		}

		// Data query
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('updated_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		$this->applyFilters($qb, $filters, $allowedRoots);

		return [
			'items' => $this->findEntities($qb),
			'total' => $total,
			'page' => $page,
			'limit' => $limit,
		];
	}

	/**
	 * Return all matching rows for CSV export (capped safely at 50,000 rows).
	 *
	 * @param array<string, mixed> $filters
	 * @param string[] $allowedRoots
	 * @return ArchiveEntry[]
	 */
	public function searchAllForExport(array $filters, array $allowedRoots): array {
		if (empty($allowedRoots)) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('updated_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults(50000);
		$this->applyFilters($qb, $filters, $allowedRoots);

		return $this->findEntities($qb);
	}

	/**
	 * @param array<string, mixed> $filters
	 * @param string[] $allowedRoots
	 */
	private function applyFilters(IQueryBuilder $qb, array $filters, array $allowedRoots): void {
		$qb->andWhere(
			$qb->expr()->in(
				'archive_root',
				$qb->createNamedParameter($allowedRoots, IQueryBuilder::PARAM_STR_ARRAY)
			)
		);

		$requestedRoot = trim((string)($filters['archive_root'] ?? ''));
		if ($requestedRoot !== '' && in_array($requestedRoot, $allowedRoots, true)) {
			$qb->andWhere($qb->expr()->eq('archive_root', $qb->createNamedParameter($requestedRoot)));
		}

		$workMode = trim((string)($filters['work_mode'] ?? ''));
		if ($workMode !== '') {
			$qb->andWhere($qb->expr()->eq('work_mode', $qb->createNamedParameter($workMode)));
		}

		$exactStrFields = [
			'road_class' => 'road_class',
			'structure_type' => 'structure_type',
		];
		foreach ($exactStrFields as $key => $column) {
			$val = trim((string)($filters[$key] ?? ''));
			if ($val !== '') {
				$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($val)));
			}
		}

		$exactIntFields = [
			'chainage_km' => 'chainage_km',
			'chainage_m' => 'chainage_m',
			'phase_number' => 'phase_number',
			'entry_year' => 'entry_year',
		];
		foreach ($exactIntFields as $key => $column) {
			$raw = $filters[$key] ?? null;
			if ($raw !== null && $raw !== '' && is_numeric($raw)) {
				$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter((int)$raw, IQueryBuilder::PARAM_INT)));
			}
		}

		$partialTextFields = [
			'project_name' => 'project_name',
			'package_no' => 'package_no',
			'road_zone' => 'road_zone',
			'road_circle' => 'road_circle',
			'road_division' => 'road_division',
			'gps_easting' => 'gps_easting',
			'gps_northing' => 'gps_northing',
			'drawing_no' => 'drawing_no',
			'note_no' => 'note_no',
			'struct_name' => 'struct_name',
		];
		foreach ($partialTextFields as $key => $column) {
			$val = trim((string)($filters[$key] ?? ''));
			if ($val !== '') {
				$pattern = '%' . $this->db->escapeLikeParameter($val) . '%';
				$qb->andWhere($qb->expr()->iLike($column, $qb->createNamedParameter($pattern)));
			}
		}

		// Road number filter: accept either "N-1" or "1"
		$roadNumberVal = trim((string)($filters['road_number'] ?? ''));
		if ($roadNumberVal !== '') {
			$stripped = preg_replace('/^[A-Za-z]+-/', '', $roadNumberVal) ?? $roadNumberVal;
			$patternFull = '%' . $this->db->escapeLikeParameter($roadNumberVal) . '%';
			$patternStripped = '%' . $this->db->escapeLikeParameter($stripped) . '%';
			$qb->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('road_number', $qb->createNamedParameter($patternStripped)),
				$qb->expr()->iLike('road_number', $qb->createNamedParameter($patternFull)),
				$qb->expr()->iLike('relative_path', $qb->createNamedParameter($patternFull))
			));
		}

		// Free-text keyword across all key searchable text columns
		$keyword = trim((string)($filters['q'] ?? $filters['keyword'] ?? ''));
		if ($keyword !== '') {
			$pattern = '%' . $this->db->escapeLikeParameter($keyword) . '%';
			$param = $qb->createNamedParameter($pattern);
			$qb->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('project_name', $param),
				$qb->expr()->iLike('package_no', $param),
				$qb->expr()->iLike('road_zone', $param),
				$qb->expr()->iLike('road_circle', $param),
				$qb->expr()->iLike('road_division', $param),
				$qb->expr()->iLike('road_number', $param),
				$qb->expr()->iLike('structure_type', $param),
				$qb->expr()->iLike('drawing_no', $param),
				$qb->expr()->iLike('note_no', $param),
				$qb->expr()->iLike('struct_name', $param),
				$qb->expr()->iLike('relative_path', $param),
				$qb->expr()->iLike('created_by', $param)
			));
		}
	}
}
