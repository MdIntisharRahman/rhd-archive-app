<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\AppInfo;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\RhdBridgeArchive\Listener\ArchiveGuardListener;
use OCA\RhdBridgeArchive\Listener\LoadFilesScriptsListener;
use OCA\RhdBridgeArchive\Service\ArchiveGuardContext;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\Node\BeforeNodeCreatedEvent;
use OCP\INavigationManager;
use OCP\IURLGenerator;

class Application extends App implements IBootstrap {
	public const APP_ID = 'rhd_bridge_archive_entry_app';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		// Ensure ArchiveGuardContext is shared per request across services and listeners
		$context->registerService(ArchiveGuardContext::class, static fn (): ArchiveGuardContext => new ArchiveGuardContext(), true);

		// Inject Files "+ New" menu script when the Files app loads
		$context->registerEventListener(LoadAdditionalScriptsEvent::class, LoadFilesScriptsListener::class);

		// Opt-in guard against raw folder/file creation inside archive roots
		$context->registerEventListener(BeforeNodeCreatedEvent::class, ArchiveGuardListener::class);
	}

	public function boot(IBootContext $context): void {
		$container = $context->getServerContainer();
		/** @var INavigationManager $navigationManager */
		$navigationManager = $container->get(INavigationManager::class);
		/** @var IURLGenerator $urlGenerator */
		$urlGenerator = $container->get(IURLGenerator::class);

		$navigationManager->add(static function () use ($urlGenerator): array {
			return [
				'id' => self::APP_ID,
				'order' => 15,
				'href' => $urlGenerator->linkToRoute(self::APP_ID . '.page.index'),
				'icon' => $urlGenerator->imagePath(self::APP_ID, 'app.svg'),
				'name' => 'RHD Archive Search',
			];
		});
	}
}
