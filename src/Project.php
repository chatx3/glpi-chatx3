<?php

/**
 * Projets Sage X3 du compte ChatX3 (un projet = un dossier X3), lus par l'API.
 *
 * Rien n'est recopié dans GLPI : la liste est demandée à ChatX3 à l'affichage de
 * la page de configuration, seul l'identifiant choisi est enregistré.
 *
 * @license GPLv3+
 */

namespace GlpiPlugin\Chatx3;

class Project
{
    private const ID_PATTERN = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i';

    /** Réponse de l'API, demandée une seule fois par page. */
    private static ?array $response = null;

    /**
     * Identifiant de projet reçu d'un formulaire : un UUID, ou vide.
     */
    public static function sanitize(mixed $project_id): string
    {
        $project_id = is_string($project_id) ? trim($project_id) : '';

        return preg_match(self::ID_PATTERN, $project_id) === 1 ? $project_id : '';
    }

    private static function response(): array
    {
        return self::$response ??= (new Client())->getProjects();
    }

    /**
     * État de la connexion à ChatX3, sous la clé API (rien sans clé).
     */
    public static function connectionHtml(): string
    {
        if (!(new Client())->hasApiKey()) {
            return '';
        }

        $response = self::response();
        [$class, $text] = !empty($response['success'])
            ? ['success', __('Connected to ChatX3.', 'chatx3')]
            : ['warning', sprintf(__('ChatX3 cannot be reached: %s', 'chatx3'), (string) ($response['error'] ?? 'HTTP ' . ($response['http_status'] ?? '?')))];

        return '<div class="alert alert-' . $class . ' mb-3" role="status">' . htmlspecialchars($text, ENT_QUOTES) . '</div>';
    }

    /**
     * Liste déroulante des projets (champ `project_id`). Le choix enregistré reste
     * proposé même si ChatX3 ne répond pas ou ne le rend plus.
     */
    public static function selectHtml(string $id, string $selected, string $empty_label): string
    {
        $options = ['' => $empty_label];
        foreach (self::response()['projects'] ?? [] as $project) {
            $label = sprintf('%s (%s)', $project['name'] ?? '', $project['folder'] ?? '');
            if (empty($project['x3_access'])) {
                $label .= ' — ' . __('no Sage X3 user on this ChatX3 account', 'chatx3');
            }
            $options[(string) ($project['id'] ?? '')] = $label;
        }
        if (!isset($options[$selected])) {
            $options[$selected] = sprintf(__('Unavailable folder (%s)', 'chatx3'), $selected);
        }

        $html = '<select class="form-select" name="project_id" id="' . htmlspecialchars($id, ENT_QUOTES) . '">';
        foreach ($options as $value => $label) {
            $html .= sprintf(
                '<option value="%s"%s>%s</option>',
                htmlspecialchars((string) $value, ENT_QUOTES),
                (string) $value === $selected ? ' selected' : '',
                htmlspecialchars($label, ENT_QUOTES)
            );
        }

        return $html . '</select>';
    }
}
