## ADDED Requirements

### Requirement: The admin page is one tabbed page

Learniq's admin page (`/settings/admin/learniq`) MUST be one `CnAdminSettingsShell` with the board look and an underline tab strip whose first tab is General (`general`), holding the version card and the app settings. Menu (`menu`) MUST hold the menu structure, and Action authorization (`action-rights`) MUST be the strip's last tab. The open tab MUST be kept in the address fragment (`#<id>`), and only the open tab's panel MUST be mounted. An address in the old form (`?tab=<id>`, or `#section-<id>` without a tab) MUST be rewritten to `#<id>` without a new history entry, so the link still opens its tab.

#### Scenario: The page opens on General

- **GIVEN** an administrator
- **WHEN** they open the admin page without a fragment
- **THEN** the General tab MUST be selected and the version card MUST show above the app settings
- **AND** the strip's last tab MUST read Action authorization

#### Scenario: A link opens its tab and a reload keeps it

- **GIVEN** an administrator
- **WHEN** they open `/settings/admin/learniq#menu`
- **THEN** the Menu tab MUST be selected and the menu structure section MUST show
- **AND** after a reload the Menu tab MUST still be selected
- **AND** opening General MUST put `#general` in the address and unmount the Menu panel

#### Scenario: An old link still opens its tab

- **GIVEN** an administrator with a link `/settings/admin/learniq?tab=lti#section-lti`
- **WHEN** they open it
- **THEN** the address MUST read `/settings/admin/learniq#lti` and the LTI tools tab MUST be selected
