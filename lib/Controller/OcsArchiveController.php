<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Controller;

use InvalidArgumentException;
use OCA\RhdBridgeArchive\AppInfo\Application;
use OCA\RhdBridgeArchive\Service\ArchiveService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\Files\NotPermittedException;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Authenticated OCS v2 API for external integration with acqform.rhdbridge.com.
 *
 * Base URL: /ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1/
 * Auth: HTTP Basic Auth (acqform_svc + Nextcloud App Password) + Header `OCS-APIRequest: true`
 */
class OcsArchiveController extends OCSController {
	public function __construct(
		IRequest $request,
		private ArchiveService $archiveService,
		private LoggerInterface $logger,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * POST /ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1/check
	 */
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
			$this->logger->error('OCS check error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * POST /ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1/commit
	 */
	#[NoAdminRequired]
	public function commit(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$payload = $this->request->getParams();
			$uploadedFiles = ArchiveController::extractUploadedFiles($this->request);
			$result = $this->archiveService->commit($this->userId, $payload, $uploadedFiles);
			return new DataResponse($result, Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotPermittedException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			$this->logger->error('OCS commit error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * GET /ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1/search
	 */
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
			$this->logger->error('OCS search error: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
