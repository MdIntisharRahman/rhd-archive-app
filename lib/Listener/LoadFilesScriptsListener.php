<?php

declare(strict_types=1);

namespace OCA\RhdBridgeArchive\Listener;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\RhdBridgeArchive\AppInfo\Application;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Loads the Files "+ New" menu integration bundle whenever the Nextcloud Files app opens.
 *
 * @template-implements IEventListener<LoadAdditionalScriptsEvent>
 */
class LoadFilesScriptsListener implements IEventListener {
	public function handle(Event $event): void {
		if (!($event instanceof LoadAdditionalScriptsEvent)) {
			return;
		}
		Util::addScript(Application::APP_ID, 'rhd_bridge_archive_entry_app-main');
	}
}
