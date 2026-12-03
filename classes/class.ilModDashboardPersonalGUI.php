<?php

// SPDX-FileCopyrightText: 2026 Peter Reichartz
// SPDX-License-Identifier: GPL-3.0-only

declare(strict_types=1);

use ILIAS\UI\Component\Input\Container\Form\Standard as Form;

/**
 * Persönliche Leiste anpassen: Nutzer schalten Favoriten und eigene Links ein oder aus und
 * wählen bis zu vier eigene Links aus Objekten, auf die sie zugreifen können.
 * Gespeichert wird in den Nutzereinstellungen (usr_pref), nicht in eigenen Tabellen.
 * Speichern nur als POST mit Sitzungs-Token; Titel fremder Objekte werden vor der Ausgabe maskiert.
 *
 * @ilCtrl_isCalledBy ilModDashboardPersonalGUI: ilUIPluginRouterGUI
 */
class ilModDashboardPersonalGUI implements ilCtrlSecurityInterface
{
    /** Obergrenzen, damit die Auswahl auch in großen Kursen schnell bleibt */
    private const MAX_CANDIDATES = 300;
    private const MAX_NODES = 1500;
    private const MAX_CHECKS = 2000;
    private const SKIP_TYPES = ['root', 'adm', 'usrf', 'rolf', 'itgr', 'objf', 'recf', 'mail'];

    private ilModDashboardPlugin $pl;

    public function __construct()
    {
        global $DIC;
        /** @var ilModDashboardPlugin $pl */
        $pl = $DIC['component.factory']->getPlugin('moddash');
        $this->pl = $pl;
    }

    /** „save“ ist nie ohne Token erlaubt – weder per GET noch per POST (ilCtrlSecurityInterface) */
    public function getUnsafeGetCommands(): array
    {
        return ['save'];
    }

    public function getSafePostCommands(): array
    {
        return [];
    }

    public function executeCommand(): void
    {
        global $DIC;
        $user = $DIC->user();
        $roles = $this->pl->targetRoles();
        if (!$this->pl->isActive() || $this->pl->personalParts() === [] || $user->getId() === ANONYMOUS_USER_ID
            || ($roles !== [] && !$DIC->rbac()->review()->isAssignedToAtLeastOneGivenRole($user->getId(), $roles))) {
            $this->toDashboard();
        }

        $cmd = $DIC->ctrl()->getCmd('show');
        $form = $this->form();
        if ($cmd === 'save') {
            // Zweite, vom Befehlsverteiler unabhängige Prüfung: POST, Token, nicht leeres Formular
            if (!ilModDashboardPlugin::isTrustedPost()) {
                $this->toDashboard();
            }
            try {
                $form = $form->withRequest($DIC->http()->request());
                $data = $form->getData();
            } catch (InvalidArgumentException $e) {
                // Manipulierte Eingabe (z. B. fremde ref_id): nichts speichern, Formular neu zeigen
                $form = $this->form();
                $data = null;
                $DIC->ui()->mainTemplate()->setOnScreenMessage('failure', $this->pl->txt('msg_input_invalid'));
            }
            if ($data !== null) {
                $prefs = $this->pl->personalPrefs($user);
                $parts = $this->pl->personalParts();
                if (in_array('favourites', $parts, true)) {
                    $prefs['fav'] = (bool) ($data['fav'] ?? false);
                }
                if (in_array('own', $parts, true)) {
                    $prefs['own'] = (bool) ($data['own'] ?? false);
                    $links = [];
                    for ($i = 1; $i <= ilModDashboardPlugin::MAX_PERSONAL_LINKS; $i++) {
                        $v = $data['link' . $i] ?? null;
                        // Nur ganze Zahlen; das Auswahlfeld lässt ohnehin nur angebotene Objekte zu
                        if (is_string($v) && ctype_digit($v) && (int) $v > 0) {
                            $links[] = (int) $v;
                        }
                    }
                    $prefs['links'] = $links;
                }
                $this->pl->setPersonalPrefs($user, $prefs);
                $DIC->ui()->mainTemplate()->setOnScreenMessage('success', $this->pl->txt('mine_saved'), true);
                $this->toDashboard();
            }
        }

        $tpl = $DIC->ui()->mainTemplate();
        $tpl->loadStandardTemplate();
        $tpl->setTitle($this->pl->txt('mine_title'));
        $tpl->setDescription($this->pl->txt('mine_description'));
        $DIC->tabs()->setBackTarget($DIC->language()->txt('back'), $this->dashboardUrl());
        $tpl->setContent($DIC->ui()->renderer()->render($form));
        $tpl->printToStdout();
    }

    private function form(): Form
    {
        global $DIC;
        $f = $DIC->ui()->factory()->input()->field();
        $parts = $this->pl->personalParts();
        $prefs = $this->pl->personalPrefs($DIC->user());
        $inputs = [];

        if (in_array('favourites', $parts, true)) {
            $inputs['fav'] = $f->checkbox($this->pl->txt('mine_use_fav'), $this->pl->txt('mine_use_fav_info'))
                ->withValue($prefs['fav']);
        }
        if (in_array('own', $parts, true)) {
            $inputs['own'] = $f->checkbox($this->pl->txt('mine_use_own'), $this->pl->txt('mine_use_own_info'))
                ->withValue($prefs['own']);
            $options = $this->candidates();
            for ($i = 1; $i <= ilModDashboardPlugin::MAX_PERSONAL_LINKS; $i++) {
                $current = (string) ($prefs['links'][$i - 1] ?? '');
                $select = $f->select(sprintf($this->pl->txt('mine_link_n'), $i), $options);
                if ($current !== '' && isset($options[$current])) {
                    $select = $select->withValue($current);
                }
                $inputs['link' . $i] = $select;
            }
        }

        return $DIC->ui()->factory()->input()->container()->form()->standard(
            $DIC->ctrl()->getFormAction($this, 'save'),
            $inputs
        );
    }

    /**
     * Wählbare Objekte: Kurse und Gruppen, in denen der Nutzer Mitglied ist, samt lesbarem Inhalt,
     * dazu Favoriten und zuletzt besuchte Objekte. Schlüssel = ref_id.
     * @return array<string,string>
     */
    private function candidates(): array
    {
        global $DIC;
        $user_id = $DIC->user()->getId();
        $tree = $DIC->repositoryTree();
        $access = $DIC->access();
        $refs = [];

        // Bereits gewählte Links zuerst, damit sie auswählbar bleiben, solange der Zugriff besteht
        foreach ($this->pl->personalPrefs($DIC->user())['links'] as $ref) {
            $refs[$ref] = 0;
        }
        foreach (ilParticipants::_getMembershipByType($user_id, ['crs', 'grp']) as $obj_id) {
            foreach (ilObject::_getAllReferences((int) $obj_id) as $ref) {
                $ref = (int) $ref;
                if (!$tree->isInTree($ref)) {
                    continue;
                }
                $refs[$ref] = $ref;
                // Nur die IDs laden (ohne Objektdaten) und früh begrenzen
                foreach (array_slice($tree->getSubTree($tree->getNodeData($ref), false), 0, self::MAX_NODES) as $child) {
                    $refs[(int) $child] ??= $ref;
                }
            }
        }
        foreach ((new ilFavouritesManager())->getFavouritesOfUser($user_id) as $fav) {
            $refs[(int) $fav['ref_id']] ??= 0;
        }
        foreach ($DIC['ilNavigationHistory']->getItems() as $it) {
            $refs[(int) $it['ref_id']] ??= 0;
        }

        $options = [];
        $checks = 0;
        foreach ($refs as $ref => $container) {
            if (count($options) >= self::MAX_CANDIDATES || ++$checks > self::MAX_CHECKS) {
                break;
            }
            if ($ref <= 0 || !$tree->isInTree($ref)) {
                continue;
            }
            $obj = ilObject::_lookupObjId($ref);
            $type = ilObject::_lookupType($obj);
            if (in_array($type, self::SKIP_TYPES, true) || !ilModDashboardPlugin::isLinkableType($type)
                || !$access->checkAccess('read', '', $ref)) {
                continue;
            }
            // Ort: der Kurs bzw. die Gruppe, aus der das Objekt stammt, sonst das übergeordnete Objekt
            if ($container <= 0 || $container === $ref) {
                $parent = (int) $tree->getParentId($ref);
                $container = $parent > ROOT_FOLDER_ID ? $parent : 0;
            }
            $label = ilObject::_lookupTitle($obj) . ' (' . ilModDashboardPlugin::typeName($type);
            if ($container > 0) {
                $label .= ' · ' . ilObject::_lookupTitle(ilObject::_lookupObjId($container));
            }
            // Das Auswahlfeld von ILIAS gibt Optionstexte unmaskiert aus – Titel stammen von anderen Nutzern
            $options[(string) $ref] = ilModDashboardPlugin::esc($label . ')');
        }
        // Gleich lautende Einträge (z. B. Verknüpfungen) unterscheidbar machen
        $counts = array_count_values($options);
        foreach ($options as $ref => $label) {
            if ($counts[$label] > 1) {
                $options[$ref] = $label . ' – ID ' . $ref;
            }
        }
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);
        return $options;
    }

    private function dashboardUrl(): string
    {
        global $DIC;
        return $DIC->ctrl()->getLinkTargetByClass([ilDashboardGUI::class], 'show');
    }

    private function toDashboard(): never
    {
        global $DIC;
        $DIC->ctrl()->redirectToURL($this->dashboardUrl());
        exit;
    }
}
