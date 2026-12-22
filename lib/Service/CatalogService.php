<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Service;

use InvalidArgumentException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Manages the PostgreSQL-backed RHD reference catalog (Zones, Circles, Divisions,
 * Road Numbers, and Dropdown options), automatically seeding from bundled JSON
 * datasets and providing Administrator-only management operations.
 */
class CatalogService {
	public const ALLOWED_DROPDOWN_CATEGORIES = [
		'structure_type',
		'road_class',
	];

	private const DEFAULT_DROPDOWNS = [
		['category' => 'structure_type', 'value' => 'Bridge', 'label' => 'Bridge', 'sort_order' => 10],
		['category' => 'structure_type', 'value' => 'Culvert', 'label' => 'Culvert', 'sort_order' => 20],
		['category' => 'structure_type', 'value' => 'Others', 'label' => 'Others', 'sort_order' => 30],
		['category' => 'road_class', 'value' => 'N', 'label' => 'N - National Highway', 'sort_order' => 10],
		['category' => 'road_class', 'value' => 'R', 'label' => 'R - Regional Highway', 'sort_order' => 20],
		['category' => 'road_class', 'value' => 'Z', 'label' => 'Z - Zilla Road', 'sort_order' => 30],
	];

	private bool $seededChecked = false;

	public function __construct(
		private IDBConnection $db,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Ensure bundled RHD zones, circles, divisions, roads, and default dropdowns
	 * are seeded into PostgreSQL on first use.
	 */
	public function ensureSeeded(): void {
		if ($this->seededChecked) {
			return;
		}
		$this->seededChecked = true;

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))->from('rhd_archive_zones');
		$res = $qb->executeQuery();
		$zoneCount = (int)($res->fetchOne() ?: 0);
		$res->closeCursor();

		$qbDrop = $this->db->getQueryBuilder();
		$qbDrop->select($qbDrop->func()->count('*', 'cnt'))->from('rhd_archive_dropdowns');
		$resDrop = $qbDrop->executeQuery();
		$dropCount = (int)($resDrop->fetchOne() ?: 0);
		$resDrop->closeCursor();

		if ($zoneCount > 0 && $dropCount > 0) {
			return;
		}

		$now = time();
		$dataDir = dirname(__DIR__, 2) . '/data';

		$this->db->beginTransaction();
		try {
			if ($dropCount === 0) {
				foreach (self::DEFAULT_DROPDOWNS as $item) {
					$ins = $this->db->getQueryBuilder();
					$ins->insert('rhd_archive_dropdowns')->values([
						'category' => $ins->createNamedParameter($item['category']),
						'value' => $ins->createNamedParameter($item['value']),
						'label' => $ins->createNamedParameter($item['label']),
						'sort_order' => $ins->createNamedParameter($item['sort_order'], IQueryBuilder::PARAM_INT),
						'is_active' => $ins->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
						'created_by' => $ins->createNamedParameter('system'),
						'created_at' => $ins->createNamedParameter($now, IQueryBuilder::PARAM_INT),
					]);
					$ins->executeStatement();
				}
			}

			if ($zoneCount === 0) {
				$zonesFile = $dataDir . '/zones-rhd.json';
				$roadsFile = $dataDir . '/roads-rhd.json';

				/** @var array<int, int> $extDivisionIdToDbId */
				$extDivisionIdToDbId = [];

				if (is_file($zonesFile)) {
					$rawZones = file_get_contents($zonesFile);
					$zonesData = is_string($rawZones) ? json_decode($rawZones, true) : null;
					if (is_array($zonesData)) {
						foreach ($zonesData as $zone) {
							$zoneCode = trim((string)($zone['code'] ?? ''));
							$zoneName = trim((string)($zone['name'] ?? ''));
							if ($zoneCode === '' || $zoneName === '') {
								continue;
							}

							$insZone = $this->db->getQueryBuilder();
							$insZone->insert('rhd_archive_zones')->values([
								'external_id' => $insZone->createNamedParameter(isset($zone['id']) ? (int)$zone['id'] : null, IQueryBuilder::PARAM_INT),
								'code' => $insZone->createNamedParameter($zoneCode),
								'name' => $insZone->createNamedParameter($zoneName),
								'is_active' => $insZone->createNamedParameter((bool)($zone['is_active'] ?? true), IQueryBuilder::PARAM_BOOL),
								'created_by' => $insZone->createNamedParameter('system'),
								'created_at' => $insZone->createNamedParameter($now, IQueryBuilder::PARAM_INT),
							]);
							$insZone->executeStatement();
							$dbZoneId = (int)$this->db->lastInsertId('*PREFIX*rhd_archive_zones');

							$circles = $zone['circles'] ?? [];
							if (!is_array($circles)) {
								continue;
							}
							foreach ($circles as $circle) {
								$circleCode = trim((string)($circle['code'] ?? ''));
								$circleName = trim((string)($circle['name'] ?? ''));
								if ($circleCode === '' || $circleName === '') {
									continue;
								}

								$insCircle = $this->db->getQueryBuilder();
								$insCircle->insert('rhd_archive_circles')->values([
									'zone_id' => $insCircle->createNamedParameter($dbZoneId, IQueryBuilder::PARAM_INT),
									'external_id' => $insCircle->createNamedParameter(isset($circle['id']) ? (int)$circle['id'] : null, IQueryBuilder::PARAM_INT),
									'code' => $insCircle->createNamedParameter($circleCode),
									'name' => $insCircle->createNamedParameter($circleName),
									'is_active' => $insCircle->createNamedParameter((bool)($circle['is_active'] ?? true), IQueryBuilder::PARAM_BOOL),
									'created_by' => $insCircle->createNamedParameter('system'),
									'created_at' => $insCircle->createNamedParameter($now, IQueryBuilder::PARAM_INT),
								]);
								$insCircle->executeStatement();
								$dbCircleId = (int)$this->db->lastInsertId('*PREFIX*rhd_archive_circles');

								$divisions = $circle['divisions'] ?? [];
								if (!is_array($divisions)) {
									continue;
								}
								foreach ($divisions as $division) {
									$divCode = trim((string)($division['code'] ?? ''));
									$divName = trim((string)($division['name'] ?? ''));
									if ($divCode === '' || $divName === '') {
										continue;
									}
									$extDivId = isset($division['id']) ? (int)$division['id'] : null;

									$insDiv = $this->db->getQueryBuilder();
									$insDiv->insert('rhd_archive_divisions')->values([
										'circle_id' => $insDiv->createNamedParameter($dbCircleId, IQueryBuilder::PARAM_INT),
										'external_id' => $insDiv->createNamedParameter($extDivId, IQueryBuilder::PARAM_INT),
										'code' => $insDiv->createNamedParameter($divCode),
										'name' => $insDiv->createNamedParameter($divName),
										'is_active' => $insDiv->createNamedParameter((bool)($division['is_active'] ?? true), IQueryBuilder::PARAM_BOOL),
										'created_by' => $insDiv->createNamedParameter('system'),
										'created_at' => $insDiv->createNamedParameter($now, IQueryBuilder::PARAM_INT),
									]);
									$insDiv->executeStatement();
									$dbDivId = (int)$this->db->lastInsertId('*PREFIX*rhd_archive_divisions');
									if ($extDivId !== null) {
										$extDivisionIdToDbId[$extDivId] = $dbDivId;
									}
								}
							}
						}
					}
				}

				if (is_file($roadsFile)) {
					$rawRoads = file_get_contents($roadsFile);
					$roadsData = is_string($rawRoads) ? json_decode($rawRoads, true) : null;
					if (is_array($roadsData)) {
						$typeMap = [1 => 'N', 2 => 'R', 3 => 'Z'];
						foreach ($roadsData as $road) {
							$roadNumber = trim((string)($road['road_number'] ?? ''));
							if ($roadNumber === '') {
								continue;
							}
							$roadTypeId = (int)($road['road_type_id'] ?? 0);
							$roadClass = $typeMap[$roadTypeId] ?? strtoupper(substr($roadNumber, 0, 1));
							if (!in_array($roadClass, ['N', 'R', 'Z'], true)) {
								$roadClass = 'N';
							}

							$extDivId = isset($road['division_id']) ? (int)$road['division_id'] : null;
							$dbDivId = ($extDivId !== null && isset($extDivisionIdToDbId[$extDivId]))
								? $extDivisionIdToDbId[$extDivId]
								: null;

							$insRoad = $this->db->getQueryBuilder();
							$insRoad->insert('rhd_archive_roads')->values([
								'road_class' => $insRoad->createNamedParameter($roadClass),
								'road_number' => $insRoad->createNamedParameter($roadNumber),
								'road_name' => $insRoad->createNamedParameter(
									isset($road['road_name']) ? mb_substr(trim((string)$road['road_name']), 0, 255) : null
								),
								'division_id' => $insRoad->createNamedParameter($dbDivId, IQueryBuilder::PARAM_INT),
								'length_km' => $insRoad->createNamedParameter(
									isset($road['length_km']) ? (string)$road['length_km'] : null
								),
								'is_active' => $insRoad->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
								'created_by' => $insRoad->createNamedParameter('system'),
								'created_at' => $insRoad->createNamedParameter($now, IQueryBuilder::PARAM_INT),
							]);
							$insRoad->executeStatement();
						}
					}
				}
			}

			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			$this->logger->error('Failed to seed RHD catalog tables: ' . $e->getMessage(), ['app' => 'rhd_bridge_archive_entry_app']);
			throw new RuntimeException('Failed to initialize RHD reference catalog: ' . $e->getMessage(), 0, $e);
		}
	}

	/**
	 * Fetch the full active catalog for dropdowns (nested zones->circles->divisions, roads, dropdowns).
	 *
	 * @return array<string, mixed>
	 */
	public function getCatalog(): array {
		$this->ensureSeeded();

		// Zones
		$zQb = $this->db->getQueryBuilder();
		$zQb->select('*')
			->from('rhd_archive_zones')
			->where($zQb->expr()->eq('is_active', $zQb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('name', 'ASC');
		$zonesRows = $zQb->executeQuery()->fetchAll();

		// Circles
		$cQb = $this->db->getQueryBuilder();
		$cQb->select('*')
			->from('rhd_archive_circles')
			->where($cQb->expr()->eq('is_active', $cQb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('name', 'ASC');
		$circlesRows = $cQb->executeQuery()->fetchAll();

		// Divisions
		$dQb = $this->db->getQueryBuilder();
		$dQb->select('*')
			->from('rhd_archive_divisions')
			->where($dQb->expr()->eq('is_active', $dQb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('name', 'ASC');
		$divisionsRows = $dQb->executeQuery()->fetchAll();

		$divisionsByCircle = [];
		foreach ($divisionsRows as $row) {
			$cid = (int)$row['circle_id'];
			$divisionsByCircle[$cid][] = [
				'id' => (int)$row['id'],
				'circle_id' => $cid,
				'code' => (string)$row['code'],
				'name' => (string)$row['name'],
			];
		}

		$circlesByZone = [];
		foreach ($circlesRows as $row) {
			$zid = (int)$row['zone_id'];
			$cid = (int)$row['id'];
			$circlesByZone[$zid][] = [
				'id' => $cid,
				'zone_id' => $zid,
				'code' => (string)$row['code'],
				'name' => (string)$row['name'],
				'divisions' => $divisionsByCircle[$cid] ?? [],
			];
		}

		$zones = [];
		foreach ($zonesRows as $row) {
			$zid = (int)$row['id'];
			$zones[] = [
				'id' => $zid,
				'code' => (string)$row['code'],
				'name' => (string)$row['name'],
				'circles' => $circlesByZone[$zid] ?? [],
			];
		}

		// Roads
		$rQb = $this->db->getQueryBuilder();
		$rQb->select('*')
			->from('rhd_archive_roads')
			->where($rQb->expr()->eq('is_active', $rQb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('road_class', 'ASC')
			->addOrderBy('road_number', 'ASC');
		$roadsRows = $rQb->executeQuery()->fetchAll();

		$roads = [];
		foreach ($roadsRows as $row) {
			$roads[] = [
				'id' => (int)$row['id'],
				'road_class' => (string)$row['road_class'],
				'road_number' => (string)$row['road_number'],
				'road_name' => $row['road_name'] !== null ? (string)$row['road_name'] : '',
				'division_id' => $row['division_id'] !== null ? (int)$row['division_id'] : null,
				'length_km' => $row['length_km'] !== null ? (string)$row['length_km'] : null,
			];
		}

		// Dropdowns
		$ddQb = $this->db->getQueryBuilder();
		$ddQb->select('*')
			->from('rhd_archive_dropdowns')
			->where($ddQb->expr()->eq('is_active', $ddQb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('sort_order', 'ASC')
			->addOrderBy('label', 'ASC');
		$dropdownRows = $ddQb->executeQuery()->fetchAll();

		$dropdowns = [
			'structure_type' => [],
			'road_class' => [],
		];
		foreach ($dropdownRows as $row) {
			$cat = (string)$row['category'];
			$dropdowns[$cat][] = [
				'id' => (int)$row['id'],
				'category' => $cat,
				'value' => (string)$row['value'],
				'label' => (string)$row['label'],
				'sort_order' => (int)$row['sort_order'],
			];
		}

		return [
			'zones' => $zones,
			'roads' => $roads,
			'dropdowns' => $dropdowns,
		];
	}

	/**
	 * @return string[]
	 */
	public function getAllowedValues(string $category): array {
		$this->ensureSeeded();
		$qb = $this->db->getQueryBuilder();
		$qb->select('value')
			->from('rhd_archive_dropdowns')
			->where($qb->expr()->eq('category', $qb->createNamedParameter($category)))
			->andWhere($qb->expr()->eq('is_active', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
		$rows = $qb->executeQuery()->fetchAll();
		return array_map(static fn (array $r): string => (string)$r['value'], $rows);
	}

	public function addZone(string $name, string $code, string $adminUserId): array {
		$this->ensureSeeded();
		$name = $this->cleanLabel($name, 'Zone name', 160);
		$code = $this->normalizeCode($code !== '' ? $code : $name, 'ZONE');

		$ins = $this->db->getQueryBuilder();
		$ins->insert('rhd_archive_zones')->values([
			'code' => $ins->createNamedParameter($code),
			'name' => $ins->createNamedParameter($name),
			'is_active' => $ins->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
			'created_by' => $ins->createNamedParameter($adminUserId),
			'created_at' => $ins->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$ins->executeStatement();

		return [
			'id' => (int)$this->db->lastInsertId('*PREFIX*rhd_archive_zones'),
			'code' => $code,
			'name' => $name,
		];
	}

	public function addCircle(int $zoneId, string $name, string $code, string $adminUserId): array {
		$this->ensureSeeded();
		if ($zoneId <= 0) {
			throw new InvalidArgumentException('A valid Zone must be selected.');
		}
		$name = $this->cleanLabel($name, 'Circle name', 160);
		$code = $this->normalizeCode($code !== '' ? $code : ('CIR_' . $name), 'CIR');

		$ins = $this->db->getQueryBuilder();
		$ins->insert('rhd_archive_circles')->values([
			'zone_id' => $ins->createNamedParameter($zoneId, IQueryBuilder::PARAM_INT),
			'code' => $ins->createNamedParameter($code),
			'name' => $ins->createNamedParameter($name),
			'is_active' => $ins->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
			'created_by' => $ins->createNamedParameter($adminUserId),
			'created_at' => $ins->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$ins->executeStatement();

		return [
			'id' => (int)$this->db->lastInsertId('*PREFIX*rhd_archive_circles'),
			'zone_id' => $zoneId,
			'code' => $code,
			'name' => $name,
		];
	}

	public function addDivision(int $circleId, string $name, string $code, string $adminUserId): array {
		$this->ensureSeeded();
		if ($circleId <= 0) {
			throw new InvalidArgumentException('A valid Circle must be selected.');
		}
		$name = $this->cleanLabel($name, 'Division name', 160);
		$code = $this->normalizeCode($code !== '' ? $code : ('DIV_' . $name), 'DIV');

		$ins = $this->db->getQueryBuilder();
		$ins->insert('rhd_archive_divisions')->values([
			'circle_id' => $ins->createNamedParameter($circleId, IQueryBuilder::PARAM_INT),
			'code' => $ins->createNamedParameter($code),
			'name' => $ins->createNamedParameter($name),
			'is_active' => $ins->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
			'created_by' => $ins->createNamedParameter($adminUserId),
			'created_at' => $ins->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$ins->executeStatement();

		return [
			'id' => (int)$this->db->lastInsertId('*PREFIX*rhd_archive_divisions'),
			'circle_id' => $circleId,
			'code' => $code,
			'name' => $name,
		];
	}

	public function addRoad(
		string $roadClass,
		string $roadNumber,
		string $roadName,
		?int $divisionId,
		?string $lengthKm,
		string $adminUserId,
	): array {
		$this->ensureSeeded();
		$roadClass = strtoupper(trim($roadClass));
		$allowedClasses = $this->getAllowedValues('road_class');
		if (!in_array($roadClass, $allowedClasses, true)) {
			throw new InvalidArgumentException('Invalid Road Class.');
		}

		$roadNumber = $this->cleanLabel($roadNumber, 'Road Number', 40);
		$prefix = $roadClass . '-';
		if (stripos($roadNumber, $prefix) !== 0) {
			$roadNumber = $prefix . ltrim($roadNumber, '- ');
		} else {
			$roadNumber = $prefix . substr($roadNumber, strlen($prefix));
		}

		$roadName = trim($roadName);
		$roadName = $roadName !== '' ? mb_substr($roadName, 0, 255) : null;
		$lengthKm = ($lengthKm !== null && trim($lengthKm) !== '') ? mb_substr(trim($lengthKm), 0, 32) : null;
		if ($divisionId !== null && $divisionId <= 0) {
			$divisionId = null;
		}

		$ins = $this->db->getQueryBuilder();
		$ins->insert('rhd_archive_roads')->values([
			'road_class' => $ins->createNamedParameter($roadClass),
			'road_number' => $ins->createNamedParameter($roadNumber),
			'road_name' => $ins->createNamedParameter($roadName),
			'division_id' => $ins->createNamedParameter($divisionId, IQueryBuilder::PARAM_INT),
			'length_km' => $ins->createNamedParameter($lengthKm),
			'is_active' => $ins->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
			'created_by' => $ins->createNamedParameter($adminUserId),
			'created_at' => $ins->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$ins->executeStatement();

		return [
			'id' => (int)$this->db->lastInsertId('*PREFIX*rhd_archive_roads'),
			'road_class' => $roadClass,
			'road_number' => $roadNumber,
			'road_name' => $roadName ?? '',
			'division_id' => $divisionId,
			'length_km' => $lengthKm,
		];
	}

	public function addDropdownOption(string $category, string $value, string $label, int $sortOrder, string $adminUserId): array {
		$this->ensureSeeded();
		$category = trim($category);
		if (!in_array($category, self::ALLOWED_DROPDOWN_CATEGORIES, true)) {
			throw new InvalidArgumentException('Unsupported dropdown category. Allowed: ' . implode(', ', self::ALLOWED_DROPDOWN_CATEGORIES));
		}

		$value = $this->cleanLabel($value, 'Dropdown value', 120);
		$label = trim($label) !== '' ? $this->cleanLabel($label, 'Dropdown label', 160) : $value;

		$ins = $this->db->getQueryBuilder();
		$ins->insert('rhd_archive_dropdowns')->values([
			'category' => $ins->createNamedParameter($category),
			'value' => $ins->createNamedParameter($value),
			'label' => $ins->createNamedParameter($label),
			'sort_order' => $ins->createNamedParameter($sortOrder, IQueryBuilder::PARAM_INT),
			'is_active' => $ins->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
			'created_by' => $ins->createNamedParameter($adminUserId),
			'created_at' => $ins->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$ins->executeStatement();

		return [
			'id' => (int)$this->db->lastInsertId('*PREFIX*rhd_archive_dropdowns'),
			'category' => $category,
			'value' => $value,
			'label' => $label,
			'sort_order' => $sortOrder,
		];
	}

	public function deactivateItem(string $type, int $id): void {
		$tableMap = [
			'zone' => 'rhd_archive_zones',
			'circle' => 'rhd_archive_circles',
			'division' => 'rhd_archive_divisions',
			'road' => 'rhd_archive_roads',
			'dropdown' => 'rhd_archive_dropdowns',
		];
		if (!isset($tableMap[$type])) {
			throw new InvalidArgumentException('Unsupported catalog item type.');
		}
		if ($id <= 0) {
			throw new InvalidArgumentException('Invalid item ID.');
		}

		$qb = $this->db->getQueryBuilder();
		$qb->update($tableMap[$type])
			->set('is_active', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	private function cleanLabel(string $value, string $fieldName, int $maxLength): string {
		$cleaned = preg_replace('/\s+/u', ' ', trim($value)) ?? '';
		if ($cleaned === '') {
			throw new InvalidArgumentException($fieldName . ' is required.');
		}
		if (preg_match('/[\/\\\\:*?"<>|\x00-\x1F\x7F]/u', $cleaned) === 1 || $cleaned === '.' || $cleaned === '..') {
			throw new InvalidArgumentException($fieldName . ' contains prohibited path characters.');
		}
		if (mb_strlen($cleaned) > $maxLength) {
			throw new InvalidArgumentException($fieldName . ' exceeds maximum length of ' . $maxLength . ' characters.');
		}
		return $cleaned;
	}

	private function normalizeCode(string $raw, string $prefix): string {
		$slug = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', trim($raw)) ?? '');
		$slug = trim($slug, '_');
		if ($slug === '') {
			$slug = $prefix . '_' . bin2hex(random_bytes(3));
		}
		return mb_substr($slug, 0, 56) . '_' . substr((string)time(), -4);
	}
}
