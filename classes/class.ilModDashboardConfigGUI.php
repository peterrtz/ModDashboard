<?php

// SPDX-FileCopyrightText: 2026 Peter Reichartz
// SPDX-License-Identifier: GPL-3.0-only

declare(strict_types=1);

use ILIAS\Data\Factory as DataFactory;
use ILIAS\Filesystem\Stream\Streams;
use ILIAS\UI\Component\Input\Container\Form\Standard as Form;
use ILIAS\UI\URLBuilder;

/**
 * Konfiguration: Zielgruppe (globale und lokale Rollen), Anrede, Seitentitel, Farben, Bereiche,
 * Weitermachen, besondere Tage, Schnellzugriffe mit eigenen Links und Icons, persönliche Leiste.
 * Speichern und Rollensuche nur mit Schreibrecht auf die Plugin-Verwaltung; Speichern nur als POST
 * mit Sitzungs-Token. Fremde Titel (Rollen, Kurse) werden vor der Ausgabe maskiert.
 *
 * @ilCtrl_IsCalledBy ilModDashboardConfigGUI: ilObjComponentSettingsGUI
 */
class ilModDashboardConfigGUI extends ilPluginConfigGUI implements ilCtrlSecurityInterface
{
    private const SECTIONS = ['deadline', 'recent', 'progress'];
    private const QUICK = ['courses', 'calendar', 'progress', 'repository'];

    /** „save“ ist nie ohne Token erlaubt – weder per GET noch per POST (ilCtrlSecurityInterface) */
    public function getUnsafeGetCommands(): array
    {
        return ['save'];
    }

    public function getSafePostCommands(): array
    {
        return [];
    }

    public function performCommand(string $cmd): void
    {
        global $DIC;
        if ($cmd === 'roleSearch') {
            $this->roleSearch();
        }
        $form = $this->form();

        if ($cmd === 'save') {
            // Vom Befehlsverteiler unabhängig: Schreibrecht, POST, Token, nicht leeres Formular
            if (!$this->mayWrite() || !ilModDashboardPlugin::isTrustedPost()) {
                $DIC->ui()->mainTemplate()->setOnScreenMessage('failure', $this->getPluginObject()->txt('msg_save_denied'), true);
                $DIC->ctrl()->redirect($this, 'configure');
            }
            try {
                $form = $form->withRequest($DIC->http()->request());
                $data = $form->getData();
            } catch (InvalidArgumentException $e) {
                // Manipulierte Eingabe (Wert außerhalb der Auswahl): nichts speichern
                $form = $this->form();
                $data = null;
                $DIC->ui()->mainTemplate()->setOnScreenMessage('failure', $this->getPluginObject()->txt('msg_input_invalid'));
            }
            if ($data !== null) {
                /** @var ilModDashboardPlugin $pl */
                $pl = $this->getPluginObject();
                $pl->setConf('address', ($data['look']['address'] ?? '') === 'sie' ? 'sie' : 'du');
                $pl->setConf('hide_title', (bool) $data['look']['hide_title']);
                $pl->setConf('roles', array_map('intval', $data['audience']['roles'] ?? []));
                $pl->setConf('local_roles', $pl->localRoleIds((array) ($data['audience']['local_roles'] ?? [])));
                [$mode, $colors] = (array) ($data['look']['colors'] ?? []) + ['design', []];
                $pl->setConf('colors', ['mode' => $mode === 'custom' ? 'custom' : 'design']
                    + ($mode === 'custom' ? ilModDashboardPlugin::normalizeColors((array) $colors) : (array) $pl->conf('colors')));
                $pl->setConf('sections', array_values(array_intersect(self::SECTIONS, (array) ($data['content']['sections'] ?? []))));
                $pl->setConf('resume_types', array_values(array_intersect(
                    array_keys($pl->resumeTypeOptions()),
                    (array) ($data['content']['resume_types'] ?? [])
                )));
                $pl->setConf('resume_empty', ($data['content']['resume_empty'] ?? '') === 'hide' ? 'hide' : 'hint');
                $pl->setConf('days_on', (bool) ($data['days']['days_on'] ?? false));
                $pl->setConf('days', array_values(array_intersect(ilModDashboardPlugin::SPECIAL_DAYS, (array) ($data['days']['days'] ?? []))));
                $pl->setConf('days_custom', trim((string) ($data['days']['days_custom'] ?? '')));
                $pl->setConf('quick', array_values(array_intersect(self::QUICK, (array) ($data['quick']['quick'] ?? []))));
                $pl->setConf('custom', trim((string) ($data['quick']['custom'] ?? '')));
                $pl->setConf('icon_library', (bool) ($data['quick']['icon_library'] ?? false));
                $pl->setConf('personal', array_values(array_intersect(['favourites', 'own'], (array) ($data['personal']['personal'] ?? []))));
                $DIC->ui()->mainTemplate()->setOnScreenMessage('success', $DIC->language()->txt('saved_successfully'), true);
                $DIC->ctrl()->redirect($this, 'configure');
            }
        }

        if (!$this->mayWrite()) {
            $DIC->ui()->mainTemplate()->setOnScreenMessage('info', $this->getPluginObject()->txt('msg_read_only'));
        }
        $DIC->ui()->mainTemplate()->setContent($DIC->ui()->renderer()->render($form));
    }

    /** Schreibrecht auf den Knoten „Plugins“ der Administration (der Kern verlangt dort nur Leserecht) */
    private function mayWrite(): bool
    {
        global $DIC;
        $query = $DIC->http()->wrapper()->query();
        $ref_id = $query->has('ref_id')
            ? (int) $query->retrieve('ref_id', $DIC->refinery()->byTrying([$DIC->refinery()->kindlyTo()->int(), $DIC->refinery()->always(0)]))
            : 0;
        return $ref_id > 0 && ilObject::_lookupType($ref_id, true) === 'cmps' && $DIC->access()->checkAccess('write', '', $ref_id);
    }

    /**
     * Antwort für die Autovervollständigung: lokale Rollen, deren Titel oder Container zum Suchbegriff passt.
     * Nur mit Schreibrecht – die Suche nennt Rollen und Kurstitel der ganzen Installation.
     */
    private function roleSearch(): never
    {
        global $DIC;
        /** @var ilModDashboardPlugin $pl */
        $pl = $this->getPluginObject();
        $query = $DIC->http()->wrapper()->query();
        $term = $query->has('moddash_term') ? trim((string) $query->retrieve(
            'moddash_term',
            $DIC->refinery()->byTrying([$DIC->refinery()->kindlyTo()->string(), $DIC->refinery()->always('')])
        )) : '';
        $out = [];
        if ($this->mayWrite() && mb_strlen($term) >= 2 && mb_strlen($term) <= 100) {
            foreach ($pl->searchLocalRoles($term) as $id) {
                $label = $pl->localRoleLabel($id);
                if ($label === '') {
                    continue;
                }
                // „display“ landet in der Vorschlagsliste als HTML: Bezeichnung ist bereits ohne
                // Markup-Zeichen (plainLabel), hier zusätzlich maskiert.
                $out[] = [
                    'value' => rawurlencode($label),
                    'display' => htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'searchBy' => $label,
                ];
            }
        }
        $http = $DIC->http();
        $http->saveResponse($http->response()
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody(Streams::ofString((string) json_encode($out, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT))));
        $http->sendResponse();
        $http->close();
        exit;
    }

    /**
     * Lokale Rollen als Tag-Feld mit Suche am Server (Autovervollständigung ab zwei Zeichen).
     * Bereits gewählte Rollen werden als bekannte Tags übergeben – sonst verwirft das Feld sie beim Absenden.
     * @param list<string> $selected
     */
    private function localRolesInput($f, ilModDashboardPlugin $pl, array $selected): \ILIAS\UI\Component\Input\Field\Tag
    {
        global $DIC;
        [$url, $token] = (new URLBuilder((new DataFactory())->uri(
            ILIAS_HTTP_PATH . '/' . $DIC->ctrl()->getLinkTarget($this, 'roleSearch', '', true)
        )))->acquireParameter(['moddash'], 'term');
        return $f->tag($pl->txt('cfg_local_roles'), $selected, $pl->txt('cfg_local_roles_info'))
            ->withAsyncAutocomplete($url, $token)
            ->withSuggestionsStartAfter(2)
            ->withUserCreatedTagsAllowed(false)
            ->withValue($selected);
    }

    private function form(): Form
    {
        global $DIC;
        /** @var ilModDashboardPlugin $pl */
        $pl = $this->getPluginObject();
        $f = $DIC->ui()->factory()->input()->field();

        $roles = [];
        foreach ($DIC->rbac()->review()->getGlobalRoles() as $id) {
            if ((int) $id !== SYSTEM_ROLE_ID && (int) $id !== ANONYMOUS_ROLE_ID) {
                // Das Mehrfachauswahlfeld gibt Bezeichnungen unmaskiert aus
                $roles[(string) $id] = ilModDashboardPlugin::esc(ilObjRole::_getTranslation(ilObject::_lookupTitle((int) $id)));
            }
        }
        $opts = static fn(string $prefix, array $keys): array => array_combine($keys, array_map(fn($k) => $pl->txt($prefix . $k), $keys));

        // Lokale Rollen: Suche mit Autovervollständigung (wie bei Registrierungscodes), nicht alle auflisten
        $local = array_map(fn(int $id) => $pl->localRoleLabel($id), array_map('intval', (array) $pl->conf('local_roles')));

        // Farben: aus dem Design (Skin) oder eigene Werte; eigene Werte werden auf Format und Kontrast geprüft
        $colors = (array) $pl->conf('colors') + ilModDashboardPlugin::COLOR_DEFAULTS;
        $color_check = $DIC->refinery()->custom()->constraint(
            fn($v) => !is_array($v) || ($v[0] ?? '') !== 'custom' || ilModDashboardPlugin::colorProblems(ilModDashboardPlugin::normalizeColors((array) ($v[1] ?? []))) === [],
            fn($txt, $v) => implode(' ', array_map(
                fn($k) => $pl->txt($k),
                ilModDashboardPlugin::colorProblems(ilModDashboardPlugin::normalizeColors((array) ($v[1] ?? [])))
            ))
        );
        $pickers = [];
        foreach (array_keys(ilModDashboardPlugin::COLOR_DEFAULTS) as $k) {
            $pickers[$k] = $f->colorSelect($pl->txt('cfg_color_' . $k), $pl->txt('cfg_color_' . $k . '_info'))
                ->withValue(ilModDashboardPlugin::isHexColor($colors[$k]) ? $colors[$k] : ilModDashboardPlugin::COLOR_DEFAULTS[$k]);
        }

        $custom_info = sprintf($pl->txt('cfg_custom_info'), ilModDashboardPlugin::MAX_CUSTOM_LINKS, implode(', ', $pl->listedIcons()));
        if ($pl->hasPhosphorLibrary()) {
            $custom_info .= ' ' . sprintf($pl->txt('cfg_custom_info_library'), ilModDashboardPlugin::PHOSPHOR_URL);
        }
        $resume_types = $pl->resumeTypeOptions();

        $fits = $DIC->refinery()->custom()->constraint(
            fn($v) => ilModDashboardPlugin::fits(trim((string) $v)),
            fn($txt, $v) => $pl->txt('cfg_too_long')
        );
        $custom_check = $DIC->refinery()->custom()->constraint(
            fn($v) => $pl->invalidCustomLines((string) $v) === [],
            fn($txt, $v) => sprintf($pl->txt('cfg_custom_invalid'), implode(', ', $pl->invalidCustomLines((string) $v)))
        );

        $days = [];
        foreach (ilModDashboardPlugin::SPECIAL_DAYS as $key) {
            $days[$key] = substr($key, 3, 2) . '.' . substr($key, 1, 2) . '. – ' . $pl->txt('day_' . $key);
        }
        $days_check = $DIC->refinery()->custom()->constraint(
            fn($v) => $pl->invalidDayLines((string) $v) === [],
            fn($txt, $v) => sprintf($pl->txt('cfg_days_invalid'), implode(', ', $pl->invalidDayLines((string) $v)))
        );

        // Abschnitte: Wer sieht es – wie spricht es an – was zeigt es – wohin führt es
        return $DIC->ui()->factory()->input()->container()->form()->standard(
            $DIC->ctrl()->getFormAction($this, 'save'),
            [
                'audience' => $f->section([
                    'roles' => $f->multiSelect($pl->txt('cfg_roles'), $roles, $pl->txt('cfg_roles_info'))
                        ->withValue(array_map('strval', array_intersect(array_map('strval', (array) $pl->conf('roles')), array_keys($roles)))),
                    // Bereits gewählte Rollen als bekannte Tags übergeben – sonst verwirft das
                    // Tag-Feld sie beim Absenden, weil eigene Tags nicht erlaubt sind.
                    'local_roles' => $this->localRolesInput($f, $pl, array_values(array_filter($local))),
                ], $pl->txt('cfg_sec_audience'), $pl->txt('cfg_sec_audience_info')),
                'look' => $f->section([
                    'address' => $f->radio($pl->txt('cfg_address'))
                        ->withOption('du', $pl->txt('cfg_opt_du'))
                        ->withOption('sie', $pl->txt('cfg_opt_sie'))
                        ->withValue($pl->address()),
                    'hide_title' => $f->checkbox($pl->txt('cfg_hide_title'), $pl->txt('cfg_hide_title_info'))
                        ->withValue((bool) $pl->conf('hide_title')),
                    'colors' => $f->switchableGroup([
                        'design' => $f->group([], $pl->txt('cfg_colors_design'), $pl->txt('cfg_colors_design_info')),
                        'custom' => $f->group($pickers, $pl->txt('cfg_colors_custom'), $pl->txt('cfg_colors_custom_info')),
                    ], $pl->txt('cfg_colors'))
                        ->withValue(($colors['mode'] ?? 'design') === 'custom' ? 'custom' : 'design')
                        ->withAdditionalTransformation($color_check),
                ], $pl->txt('cfg_sec_look')),
                'content' => $f->section([
                    'sections' => $f->multiSelect($pl->txt('cfg_sections'), $opts('cfg_opt_', self::SECTIONS), $pl->txt('cfg_sections_info'))
                        ->withValue($pl->confList('sections', self::SECTIONS)),
                    'resume_types' => $f->multiSelect($pl->txt('cfg_resume_types'), $resume_types, $pl->txt('cfg_resume_types_info'))
                        ->withValue($pl->confList('resume_types', array_map('strval', array_keys($resume_types)))),
                    'resume_empty' => $f->radio($pl->txt('cfg_resume_empty'))
                        ->withOption('hint', $pl->txt('cfg_resume_empty_hint'), $pl->txt('cfg_resume_empty_hint_info'))
                        ->withOption('hide', $pl->txt('cfg_resume_empty_hide'), $pl->txt('cfg_resume_empty_hide_info'))
                        ->withValue($pl->conf('resume_empty') === 'hide' ? 'hide' : 'hint'),
                ], $pl->txt('cfg_sec_content')),
                'days' => $f->section([
                    'days_on' => $f->checkbox($pl->txt('cfg_days_on'), $pl->txt('cfg_days_on_info'))
                        ->withValue((bool) $pl->conf('days_on')),
                    'days' => $f->multiSelect($pl->txt('cfg_days'), $days, $pl->txt('cfg_days_info'))
                        ->withValue($pl->confList('days', ilModDashboardPlugin::SPECIAL_DAYS)),
                    'days_custom' => $f->textarea($pl->txt('cfg_days_custom'), sprintf($pl->txt('cfg_days_custom_info'), ilModDashboardPlugin::MAX_DAY_TEXT))
                        ->withValue((string) $pl->conf('days_custom'))
                        ->withAdditionalTransformation($fits)->withAdditionalTransformation($days_check),
                ], $pl->txt('cfg_sec_days')),
                'quick' => $f->section([
                    'quick' => $f->multiSelect($pl->txt('cfg_quick'), $opts('cfg_q_', self::QUICK), $pl->txt('cfg_quick_info'))
                        ->withValue($pl->confList('quick', self::QUICK)),
                    'custom' => $f->textarea($pl->txt('cfg_custom'), $custom_info)
                        ->withValue((string) $pl->conf('custom'))
                        ->withAdditionalTransformation($fits)->withAdditionalTransformation($custom_check),
                ] + ($pl->hasPhosphorLibrary() ? [
                    'icon_library' => $f->checkbox($pl->txt('cfg_icon_library'), sprintf($pl->txt('cfg_icon_library_info'), ilModDashboardPlugin::PHOSPHOR_URL))
                        ->withValue((bool) $pl->conf('icon_library')),
                ] : []), $pl->txt('cfg_sec_quick')),
                'personal' => $f->section([
                    'personal' => $f->multiSelect($pl->txt('cfg_personal'), [
                        'favourites' => $pl->txt('cfg_personal_favourites'),
                        'own' => sprintf($pl->txt('cfg_personal_own'), ilModDashboardPlugin::MAX_PERSONAL_LINKS),
                    ], $pl->txt('cfg_personal_info'))
                        ->withValue($pl->confList('personal', ['favourites', 'own'])),
                ], $pl->txt('cfg_sec_personal'), $pl->txt('cfg_sec_personal_info')),
            ]
        );
    }
}
