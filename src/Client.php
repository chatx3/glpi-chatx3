<?php

/**
 * Client de l'API ChatX3 (documentation : https://github.com/chatx3/api-chatx3).
 *
 *   POST {url}                     { "message_content": "...", "project_id": "..." }
 *                                  avec des fichiers : mêmes champs en multipart/form-data
 *   GET  {url}/{conversation_id}   réponse d'une question encore en cours
 *   GET  {url}/projects            dossiers Sage X3 que le compte peut utiliser
 *   En-tête : x-api-key: <clé>
 *
 * Une question reçoit sa réponse dans l'appel (200, `status` = done) ou, si l'analyse
 * est longue, un numéro de suivi (202, `status` = processing) à relire plus tard.
 *
 * @license GPLv3+
 */

namespace GlpiPlugin\Chatx3;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use Toolbox;

class Client
{
    private string $url;
    private string $api_key;
    private int $timeout;

    public function __construct(?string $url = null, ?string $api_key = null, ?int $timeout = null)
    {
        $this->url     = rtrim($url ?? Config::getApiUrl(), '/');
        $this->api_key = $api_key ?? Config::getApiKey();
        $this->timeout = $timeout ?? Config::getTimeout();
    }

    /**
     * Indique si une clé API est configurée.
     */
    public function hasApiKey(): bool
    {
        return $this->api_key !== '';
    }

    /**
     * Envoie une question à ChatX3.
     *
     * @param string      $message_content Texte du ticket (prompt + contenu).
     * @param string      $project_id      Projet Sage X3 (vide = aucun).
     * @param list<array> $files           Pièces jointes à envoyer (cf. Attachment::sendable).
     *
     * @return array{success: bool, status?: string, message?: string|null, error?: string,
     *               code?: string, conversation_id?: string|null, files?: list<array>,
     *               http_status?: int, rate_limited?: bool}
     */
    public function ask(string $message_content, string $project_id = '', array $files = []): array
    {
        $payload = ['message_content' => $message_content];
        if ($project_id !== '') {
            $payload['project_id'] = $project_id;
        }

        if ($files === []) {
            // L'API rend la main en 110 s au plus : ne pas couper avant.
            return $this->request('POST', '', max($this->timeout, 120), ['json' => $payload]);
        }

        // Formulaire : les fichiers partent depuis le disque, sans être chargés en mémoire.
        $parts = [];
        foreach ($payload as $name => $contents) {
            $parts[] = ['name' => $name, 'contents' => $contents];
        }
        foreach ($files as $file) {
            $parts[] = [
                'name'     => 'files',
                'contents' => fopen($file['path'], 'rb'),
                'filename' => $file['filename'],
            ];
        }

        return $this->request('POST', '', max($this->timeout, 150), ['multipart' => $parts]);
    }

    /**
     * Relit une question dont la réponse n'était pas prête (même forme que `ask`).
     */
    public function getAnswer(string $conversation_id): array
    {
        return $this->request('GET', '/' . rawurlencode($conversation_id), 30);
    }

    /**
     * Dossiers Sage X3 utilisables par le compte (sert aussi à tester la connexion).
     *
     * @return array{success: bool, projects?: list<array>, error?: string}
     */
    public function getProjects(): array
    {
        return $this->request('GET', '/projects', 8);
    }

    /**
     * Appel HTTP : réponse JSON décodée, `success` = false et `error` en cas d'échec.
     *
     * @param array $body Corps au format Guzzle (`json` ou `multipart`), vide pour un GET.
     */
    private function request(string $method, string $path, int $timeout, array $body = []): array
    {
        if (!$this->hasApiKey()) {
            return ['success' => false, 'error' => __('No ChatX3 API key configured.', 'chatx3')];
        }

        $options = [
            'headers' => ['x-api-key' => $this->api_key, 'Accept' => 'application/json'],
        ] + $body;

        try {
            $client = new GuzzleClient([
                'timeout'         => $timeout,
                'connect_timeout' => min($timeout, 10),
                'http_errors'     => false,
            ]);

            $response = $client->request($method, $this->url . $path, $options);
            $status   = $response->getStatusCode();
            $data     = json_decode((string) $response->getBody(), true);

            if (!is_array($data)) {
                return [
                    'success'     => false,
                    'error'       => sprintf(__('Invalid response from ChatX3 (HTTP %d).', 'chatx3'), $status),
                    'http_status' => $status,
                ];
            }

            return ['http_status' => $status] + $data + ['success' => false];
        } catch (GuzzleException $e) {
            Toolbox::logInFile('chatx3', $e->getMessage() . "\n", true);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
