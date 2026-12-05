<?php

/**
 * Learniq Admin Settings (AppHost name, inert fallback)
 *
 * The class name must exist in Learniq's namespace because info.xml
 * `<settings><admin>` loads it by class name AND Learniq's domain controllers
 * reference it in `#[AuthorizedAdminSetting(AdminSettings::class)]`.
 *
 * With OpenRegister enabled, the AppHost (ADR-040) binds this name in the
 * container to its generic IDelegatedSettings form (section `learniq`,
 * priority 10), so this class is never instantiated. With OpenRegister
 * disabled nothing binds the name and Nextcloud builds this class itself:
 * it must not extend an OpenRegister class (an unresolvable parent is an
 * \Error the settings manager does not catch, which 500s every settings page)
 * and it shows nothing (no section).
 *
 * @category Settings
 * @package  OCA\Learniq\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Settings;

use OCA\Learniq\Kernel\AppIdentity;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\IDelegatedSettings;

/**
 * Learniq's admin settings name; inert while OpenRegister is disabled.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */
class AdminSettings implements IDelegatedSettings {

	/**
	 * Never rendered: the null section keeps it off every settings page.
	 *
	 * @return TemplateResponse
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getForm(): TemplateResponse {
		return new TemplateResponse(appName: AppIdentity::APP_ID, templateName: 'index', params: [], renderAs: TemplateResponse::RENDER_AS_BLANK);

	}//end getForm()

	/**
	 * No section while OpenRegister is disabled, so Nextcloud skips the form.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getSection(): ?string {
		return null;

	}//end getSection()

	/**
	 * Same priority the AppHost form uses.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getPriority(): int {
		return 10;

	}//end getPriority()

	/**
	 * No delegation name while inert.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getName(): ?string {
		return null;

	}//end getName()

	/**
	 * No delegated app config while inert.
	 *
	 * @return array<string, string[]>
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getAuthorizedAppConfig(): array {
		return [];

	}//end getAuthorizedAppConfig()
}//end class
