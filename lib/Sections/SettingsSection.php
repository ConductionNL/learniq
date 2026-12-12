<?php

/**
 * Learniq Settings Section (AppHost name, inert fallback)
 *
 * The class name must exist in Learniq's namespace because info.xml
 * `<settings><admin-section>` loads it by class name.
 *
 * With OpenRegister enabled, the AppHost (ADR-040) binds this name in the
 * container to its generic IIconSection (id `learniq`, name "Learniq", icon
 * app-dark.svg, priority 75), so this class is never instantiated. With
 * OpenRegister disabled Nextcloud builds this class itself: it must not
 * extend an OpenRegister class (an unresolvable parent is an \Error the
 * settings manager does not catch, which 500s every settings page). No
 * setting names it then, so Nextcloud does not list it.
 *
 * @category Sections
 * @package  OCA\Learniq\Sections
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

namespace OCA\Learniq\Sections;

use OCA\Learniq\Kernel\AppIdentity;
use OCP\Settings\IIconSection;

/**
 * Learniq's admin section name; empty and unlisted while OpenRegister is disabled.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */
class SettingsSection implements IIconSection {

	/**
	 * Section id, the same the AppHost section uses.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getID(): string {
		return AppIdentity::APP_ID;

	}//end getID()

	/**
	 * Section name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Learniq';

	}//end getName()

	/**
	 * Section priority, the same the AppHost section uses.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getPriority(): int {
		return 75;

	}//end getPriority()

	/**
	 * No icon while inert.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return '';

	}//end getIcon()
}//end class
