<?php
// SPDX-License-Identifier: EUPL-1.2

use OCP\Util;

$appId = OCA\Learniq\AppInfo\Application::APP_ID;
// nextcloud-vue's stylesheet is a linked file (webpack LibraryStylesheetCopy),
// not injected by the bundle: without it the admin shell draws unstyled tabs.
Util::addStyle($appId, 'nextcloud-vue');
Util::addScript($appId, $appId . '-settings');
?>
<div id="learniq-settings"></div>
