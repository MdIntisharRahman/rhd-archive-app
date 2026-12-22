<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Controller;

use OCA\RhdBridgeArchive\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IInitialStateService;
use OCP\IRequest;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IInitialStateService $initialStateService,
		private IGroupManager $groupManager,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'rhd_bridge_archive_entry_app-search');

		$isAdmin = $this->userId !== null && $this->groupManager->isAdmin($this->userId);
		$this->initialStateService->provideInitialState('user_context', [
			'userId' => $this->userId,
			'isAdmin' => $isAdmin,
		]);

		return new TemplateResponse(Application::APP_ID, 'search');
	}
}
