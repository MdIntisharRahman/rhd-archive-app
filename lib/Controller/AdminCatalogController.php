<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Controller;

use InvalidArgumentException;
use OCA\RhdBridgeArchive\AppInfo\Application;
use OCA\RhdBridgeArchive\Service\CatalogService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Administrator-only endpoints to extend the RHD master catalog
 * (Road Zones, Circles, Divisions, Road Numbers, and Dropdown options).
 *
 * Notice: #[NoAdminRequired] is intentionally omitted so Nextcloud's AppFramework
 * middleware enforces Administrator privilege, reinforced by explicit isAdmin() checks.
 */
class AdminCatalogController extends Controller {
	public function __construct(
		IRequest $request,
		private CatalogService $catalogService,
		private IGroupManager $groupManager,
		private LoggerInterface $logger,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function assertAdmin(): ?DataResponse {
		if ($this->userId === null || !$this->groupManager->isAdmin($this->userId)) {
			return new DataResponse(
				['message' => 'Administrator privilege is required to modify the RHD reference catalog.'],
				Http::STATUS_FORBIDDEN
			);
		}
		return null;
	}

	public function addZone(string $name = '', string $code = ''): DataResponse {
		if (($denied = $this->assertAdmin()) !== null) {
			return $denied;
		}
		try {
			$item = $this->catalogService->addZone($name, $code, (string)$this->userId);
			return new DataResponse(['status' => 'ok', 'item' => $item], Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('Admin addZone error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	public function addCircle(int $zone_id = 0, string $name = '', string $code = ''): DataResponse {
		if (($denied = $this->assertAdmin()) !== null) {
			return $denied;
		}
		try {
			$item = $this->catalogService->addCircle($zone_id, $name, $code, (string)$this->userId);
			return new DataResponse(['status' => 'ok', 'item' => $item], Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('Admin addCircle error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	public function addDivision(int $circle_id = 0, string $name = '', string $code = ''): DataResponse {
		if (($denied = $this->assertAdmin()) !== null) {
			return $denied;
		}
		try {
			$item = $this->catalogService->addDivision($circle_id, $name, $code, (string)$this->userId);
			return new DataResponse(['status' => 'ok', 'item' => $item], Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('Admin addDivision error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	public function addRoad(
		string $road_class = '',
		string $road_number = '',
		string $road_name = '',
		?int $division_id = null,
		?string $length_km = null,
	): DataResponse {
		if (($denied = $this->assertAdmin()) !== null) {
			return $denied;
		}
		try {
			$item = $this->catalogService->addRoad(
				$road_class,
				$road_number,
				$road_name,
				$division_id,
				$length_km,
				(string)$this->userId
			);
			return new DataResponse(['status' => 'ok', 'item' => $item], Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('Admin addRoad error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	public function addDropdown(
		string $category = '',
		string $value = '',
		string $label = '',
		int $sort_order = 100,
	): DataResponse {
		if (($denied = $this->assertAdmin()) !== null) {
			return $denied;
		}
		try {
			$item = $this->catalogService->addDropdownOption(
				$category,
				$value,
				$label,
				$sort_order,
				(string)$this->userId
			);
			return new DataResponse(['status' => 'ok', 'item' => $item], Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('Admin addDropdown error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	public function deleteItem(string $type, int $id): DataResponse {
		if (($denied = $this->assertAdmin()) !== null) {
			return $denied;
		}
		try {
			$this->catalogService->deactivateItem($type, $id);
			return new DataResponse(['status' => 'ok']);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('Admin deleteItem error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
