<?php

/**
 * Pièces jointes d'un ticket : inventaire, choix de celles envoyées à ChatX3, compte rendu dans la note.
 *
 * GLPI enregistre de la même façon (`Document`) les fichiers joints et les images collées dans la
 * description : les deux sont pris. Les limites et les formats sont ceux de l'API ChatX3
 * (https://github.com/chatx3/api-chatx3), qui refuse la question entière si un fichier ne convient pas.
 *
 * @license GPLv3+
 */

namespace GlpiPlugin\Chatx3;

use Document_Item;

class Attachment
{
    /** Nombre maximal de fichiers envoyés par ticket. */
    public const MAX_FILES = 5;

    /** Taille maximale d'un fichier, puis de l'ensemble (octets). */
    public const MAX_FILE_SIZE  = 10 * 1024 * 1024;
    public const MAX_TOTAL_SIZE = 20 * 1024 * 1024;

    /** Une image plus petite (en pixels, largeur × hauteur) est un logo ou une icône de signature. */
    private const MIN_IMAGE_AREA = 10000;

    private const EXTENSIONS = [
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xlsx', 'ppt', 'pptx',
        'txt', 'log', 'tra', 'src', 'md', 'csv', 'json', 'xml',
    ];

    /**
     * Inventorie les pièces jointes d'un ticket, dédupliquées par SHA1.
     *
     * @return list<array{id:int, filename:string, mime:string, sha1sum:string,
     *                    path:string, is_image:bool, size:int}>
     */
    public static function collect(int $tickets_id): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        if ($tickets_id <= 0) {
            return [];
        }

        $iterator = $DB->request([
            'SELECT'     => [
                'glpi_documents.id AS id',
                'glpi_documents.filename AS filename',
                'glpi_documents.mime AS mime',
                'glpi_documents.sha1sum AS sha1sum',
                'glpi_documents.filepath AS filepath',
            ],
            'FROM'       => Document_Item::getTable(),
            'INNER JOIN' => [
                'glpi_documents' => [
                    'ON' => [
                        Document_Item::getTable() => 'documents_id',
                        'glpi_documents'          => 'id',
                    ],
                ],
            ],
            'WHERE'      => [
                Document_Item::getTable() . '.itemtype' => 'Ticket',
                Document_Item::getTable() . '.items_id' => $tickets_id,
            ],
            'ORDER'      => 'glpi_documents.id ASC',
        ]);

        $seen        = [];
        $attachments = [];

        foreach ($iterator as $row) {
            $sha = (string) ($row['sha1sum'] ?? '');
            // Déduplication : même fichier collé + joint = une seule entrée.
            if ($sha !== '' && isset($seen[$sha])) {
                continue;
            }
            if ($sha !== '') {
                $seen[$sha] = true;
            }

            $mime = (string) ($row['mime'] ?? '');
            $path = (string) ($row['filepath'] ?? '');
            $full = defined('GLPI_DOC_DIR') ? GLPI_DOC_DIR . '/' . $path : '';
            $size = ($full !== '' && is_file($full)) ? (int) filesize($full) : 0;

            $attachments[] = [
                'id'       => (int) $row['id'],
                // Nom tel qu'il est envoyé, et rendu par l'API : sans caractère gênant pour un formulaire.
                'filename' => mb_substr(str_replace(['"', "\r", "\n"], "'", (string) ($row['filename'] ?? '')), -150),
                'mime'     => $mime,
                'sha1sum'  => $sha,
                'path'     => $full,
                'is_image' => str_starts_with($mime, 'image/'),
                'size'     => $size,
            ];
        }

        return $attachments;
    }

    /**
     * Pièces jointes à envoyer à ChatX3 : formats lisibles, dans les limites de l'API, sans les logos.
     *
     * @param list<array> $attachments
     * @return list<array>
     */
    public static function sendable(array $attachments): array
    {
        $sendable = [];
        $total    = 0;

        foreach ($attachments as $a) {
            $extension = strtolower(pathinfo($a['filename'], PATHINFO_EXTENSION));
            if (
                count($sendable) < self::MAX_FILES
                && in_array($extension, self::EXTENSIONS, true)
                && $a['size'] > 0
                && $a['size'] <= self::MAX_FILE_SIZE
                && $total + $a['size'] <= self::MAX_TOTAL_SIZE
                && is_readable($a['path'])
                && !self::isDecoration($a)
            ) {
                $sendable[] = $a;
                $total     += $a['size'];
            }
        }

        return $sendable;
    }

    /**
     * Logo ou icône d'une signature d'e-mail, reconnu à sa petite taille.
     */
    private static function isDecoration(array $attachment): bool
    {
        $size = $attachment['is_image'] ? @getimagesize($attachment['path']) : false;

        return $size !== false && $size[0] * $size[1] < self::MIN_IMAGE_AREA;
    }

    /**
     * Libellé court d'un type de fichier à partir du MIME (« image PNG », « PDF »…),
     * à défaut son extension (« ZIP », « XML »…).
     */
    public static function typeLabel(string $mime, string $filename = ''): string
    {
        $extension = strtoupper(pathinfo($filename, PATHINFO_EXTENSION));

        return match (true) {
            $mime === 'application/pdf'              => 'PDF',
            str_starts_with($mime, 'image/')         => 'image ' . strtoupper(substr($mime, 6)),
            str_contains($mime, 'word')              => 'Word',
            str_contains($mime, 'sheet'),
            str_contains($mime, 'excel')             => 'Excel',
            str_contains($mime, 'presentationml'),
            str_contains($mime, 'powerpoint')        => 'PowerPoint',
            $mime === 'text/plain'                   => 'texte',
            $extension !== ''                        => $extension,
            $mime === ''                             => 'inconnu',
            default                                  => $mime,
        };
    }

    /**
     * Résumé HTML des pièces jointes pour la note interne : lues par ChatX3 ou non.
     * Retourne une chaîne vide s'il n'y en a aucune.
     *
     * @param list<array> $attachments
     * @param list<array> $files Fichiers reçus par ChatX3, tels que l'API les rend (`name`, `read`).
     */
    public static function noteSummaryHtml(array $attachments, array $files = []): string
    {
        if (empty($attachments)) {
            return '';
        }

        // Par nom, dans l'ordre d'envoi : deux fichiers peuvent porter le même nom.
        $received = [];
        foreach ($files as $file) {
            $received[(string) ($file['name'] ?? '')][] = !empty($file['read']);
        }

        $read_count = 0;
        $items      = '';
        foreach ($attachments as $a) {
            $read = isset($received[$a['filename']]) ? array_shift($received[$a['filename']]) : null;
            $read_count += $read ? 1 : 0;

            $state = match ($read) {
                true    => __('read by ChatX3', 'chatx3'),
                false   => __('could not be read', 'chatx3'),
                default => __('not sent to ChatX3', 'chatx3'),
            };
            $items .= '<li>' . htmlspecialchars(
                $a['filename'] . ' — ' . self::typeLabel($a['mime'], $a['filename']) . ' — ' . $state,
                ENT_QUOTES
            ) . '</li>';
        }

        $count = count($attachments);
        $title = sprintf(
            _n('%1$d attachment, %2$d read by ChatX3', '%1$d attachments, %2$d read by ChatX3', $count, 'chatx3'),
            $count,
            $read_count
        );

        return '<p><strong>📎 ' . htmlspecialchars($title, ENT_QUOTES) . '</strong></p><ul>' . $items . '</ul>';
    }

    /**
     * Ligne de contexte ajoutée au message : noms des fichiers que ChatX3 ne reçoit pas
     * (un nom porte parfois un code d'erreur), sauf les logos.
     *
     * @param list<array> $attachments
     * @param list<array> $sent        Pièces jointes envoyées avec le message.
     */
    public static function messageContext(array $attachments, array $sent = []): string
    {
        $sent_ids = array_column($sent, 'id');
        $names    = [];
        foreach ($attachments as $a) {
            if (!in_array($a['id'], $sent_ids, true) && !self::isDecoration($a)) {
                $names[] = $a['filename'];
            }
        }
        if ($names === []) {
            return '';
        }

        return "Pièces jointes au ticket (non transmises, l'assistant ne peut pas les ouvrir) : "
            . implode(', ', $names);
    }
}
