<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MediaUser;
use App\Models\Server;
use App\Repositories\MediaUserRepository;
use App\Repositories\ServerRepository;
use App\Services\Media\JellyfinService;
use Core\Logger;

/**
 * Acceso a servicios media: Plex, Jellyfin o ambos en la misma ficha.
 *
 * Invariante:
 * - Si hay Plex → media_users.server_id apunta al Plex (external_id = Plex).
 * - Si además hay Jellyfin → jellyfin_server_id / jellyfin_external_id.
 * - Si solo Jellyfin → server_id = Jellyfin (sin jellyfin_server_id).
 */
final class MediaUserAccessService
{
    public function __construct(
        private MediaUserRepository $mediaUsers = new MediaUserRepository(),
        private ServerRepository $servers = new ServerRepository(),
        private MediaUserProvisioningService $provisioning = new MediaUserProvisioningService(),
        private MediaUserManagementService $management = new MediaUserManagementService(),
        private AuditService $audit = new AuditService(),
    ) {
    }

    /**
     * @return array{
     *   plex_enabled: bool,
     *   jellyfin_enabled: bool,
     *   plex_server: ?Server,
     *   jellyfin_server: ?Server,
     *   plex_server_id: ?int,
     *   jellyfin_server_id: ?int,
     *   default_plex_id: ?int,
     *   default_jellyfin_id: ?int,
     *   label: string
     * }
     */
    public function state(MediaUser $user): array
    {
        $this->mediaUsers->ensureDualAccessColumns();
        $tenantId = (int) ($user->tenant_id ?? 1);
        $defaultPlex = $this->servers->findDefaultByTenant($tenantId, 'plex');
        $defaultJelly = $this->servers->findDefaultByTenant($tenantId, 'jellyfin');

        $primary = !empty($user->server_id) ? Server::find((int) $user->server_id) : null;
        $secondaryJelly = !empty($user->jellyfin_server_id)
            ? Server::find((int) $user->jellyfin_server_id)
            : null;

        $plexServer = ($primary !== null && $primary->type === 'plex') ? $primary : null;
        $jellyServer = null;
        if ($primary !== null && $primary->type === 'jellyfin') {
            $jellyServer = $primary;
        } elseif ($secondaryJelly !== null && $secondaryJelly->type === 'jellyfin') {
            $jellyServer = $secondaryJelly;
        }

        $plexEnabled = $plexServer !== null;
        $jellyEnabled = $jellyServer !== null;

        $label = match (true) {
            $plexEnabled && $jellyEnabled => 'Plex + Jellyfin',
            $plexEnabled => 'Solo Plex',
            $jellyEnabled => 'Solo Jellyfin',
            default => 'Sin servicio',
        };

        return [
            'plex_enabled' => $plexEnabled,
            'jellyfin_enabled' => $jellyEnabled,
            'plex_server' => $plexServer,
            'jellyfin_server' => $jellyServer,
            'plex_server_id' => $plexServer?->id ? (int) $plexServer->id : null,
            'jellyfin_server_id' => $jellyServer?->id ? (int) $jellyServer->id : null,
            'default_plex_id' => $defaultPlex?->id ? (int) $defaultPlex->id : null,
            'default_jellyfin_id' => $defaultJelly?->id ? (int) $defaultJelly->id : null,
            'label' => $label,
        ];
    }

    public function jellyfinServer(MediaUser $user): ?Server
    {
        return $this->state($user)['jellyfin_server'];
    }

    public function jellyfinExternalId(MediaUser $user): string
    {
        $this->mediaUsers->ensureDualAccessColumns();
        $state = $this->state($user);
        if ($state['jellyfin_server'] === null) {
            return '';
        }

        $primary = !empty($user->server_id) ? Server::find((int) $user->server_id) : null;
        if ($primary !== null && $primary->type === 'jellyfin') {
            return trim((string) ($user->external_id ?? ''));
        }

        return trim((string) ($user->jellyfin_external_id ?? ''));
    }

    /**
     * Activa/desactiva Plex y/o Jellyfin (al menos uno debe quedar activo).
     *
     * @return array{success: bool, message: string, state?: array<string, mixed>, password?: string, username?: string, credentials_text?: string}
     */
    public function setAccess(MediaUser $user, bool $wantPlex, bool $wantJellyfin): array
    {
        $this->mediaUsers->ensureDualAccessColumns();
        $this->mediaUsers->ensureJellyfinPasswordColumn();

        if (!$wantPlex && !$wantJellyfin) {
            return ['success' => false, 'message' => 'Elige al menos un servicio (Plex, Jellyfin o ambos).'];
        }

        $tenantId = (int) ($user->tenant_id ?? 1);
        $defaultPlex = $this->servers->findDefaultByTenant($tenantId, 'plex');
        $defaultJelly = $this->servers->findDefaultByTenant($tenantId, 'jellyfin');

        if ($wantPlex && $defaultPlex === null) {
            return ['success' => false, 'message' => 'No hay servidor Plex por defecto. Configúralo en Servidores.'];
        }
        if ($wantJellyfin && $defaultJelly === null) {
            return ['success' => false, 'message' => 'No hay servidor Jellyfin por defecto. Configúralo en Servidores.'];
        }

        $before = $this->state($user);
        $notes = [];
        $password = null;
        $username = null;

        try {
            if ($wantPlex && $wantJellyfin) {
                $this->ensureJellyfinAsSecondary($user, $defaultJelly);
                $moved = $this->ensurePlexAsPrimary($user, $defaultPlex);
                if ($moved !== null) {
                    $notes[] = $moved;
                }
                $jf = $this->ensureJellyfinProvisioned($user, $defaultJelly);
                if (empty($jf['success'])) {
                    return ['success' => false, 'message' => (string) ($jf['message'] ?? 'No se pudo activar Jellyfin.')];
                }
                if (!empty($jf['password'])) {
                    $password = (string) $jf['password'];
                    $username = (string) ($jf['username'] ?? $user->username);
                }
                $notes[] = (string) ($jf['message'] ?? 'Jellyfin activo.');
                $plexNote = $this->ensurePlexProvisioned($user, $defaultPlex);
                if ($plexNote !== null) {
                    $notes[] = $plexNote;
                }
            } elseif ($wantPlex) {
                $this->disableJellyfinAccess($user);
                $notes[] = 'Jellyfin desactivado.';
                $moved = $this->ensurePlexAsPrimary($user, $defaultPlex);
                if ($moved !== null) {
                    $notes[] = $moved;
                }
                $plexNote = $this->ensurePlexProvisioned($user, $defaultPlex);
                $notes[] = $plexNote ?? 'Plex activo.';
            } else {
                $this->disablePlexAccess($user);
                $notes[] = 'Plex desactivado.';
                $this->ensureJellyfinAsPrimary($user, $defaultJelly);
                $jf = $this->ensureJellyfinProvisioned($user, $defaultJelly, asPrimary: true);
                if (empty($jf['success'])) {
                    return ['success' => false, 'message' => (string) ($jf['message'] ?? 'No se pudo activar Jellyfin.')];
                }
                if (!empty($jf['password'])) {
                    $password = (string) $jf['password'];
                    $username = (string) ($jf['username'] ?? $user->username);
                }
                $notes[] = (string) ($jf['message'] ?? 'Jellyfin activo.');
            }
        } catch (\Throwable $e) {
            Logger::error('setAccess failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error al cambiar accesos: ' . $e->getMessage()];
        }

        $fresh = $this->mediaUsers->findByUuid((string) $user->uuid) ?? $user;
        $after = $this->state($fresh);
        $this->audit->log('media_user.access_updated', 'media_user', (int) $fresh->id, [
            'plex' => $before['plex_enabled'],
            'jellyfin' => $before['jellyfin_enabled'],
        ], [
            'plex' => $after['plex_enabled'],
            'jellyfin' => $after['jellyfin_enabled'],
        ]);

        $result = [
            'success' => true,
            'message' => $after['label'] . '. ' . implode(' ', $notes),
            'state' => [
                'plex_enabled' => $after['plex_enabled'],
                'jellyfin_enabled' => $after['jellyfin_enabled'],
                'plex_server_id' => $after['plex_server_id'],
                'jellyfin_server_id' => $after['jellyfin_server_id'],
                'label' => $after['label'],
                'plex_server_name' => $after['plex_server']?->name,
                'jellyfin_server_name' => $after['jellyfin_server']?->name,
            ],
        ];

        if ($password !== null && $password !== '') {
            $result['password'] = $password;
            $result['username'] = $username ?? (string) $fresh->username;
            $jfServer = $after['jellyfin_server'];
            if ($jfServer !== null) {
                $result['credentials_text'] = $this->provisioning->credentialsShareText($fresh, $jfServer, $password);
            }
        }

        return $result;
    }

    private function ensureJellyfinAsSecondary(MediaUser $user, Server $jellyDefault): void
    {
        $primary = !empty($user->server_id) ? Server::find((int) $user->server_id) : null;
        if ($primary !== null && $primary->type === 'jellyfin') {
            $user->jellyfin_server_id = (int) $primary->id;
            $user->jellyfin_external_id = trim((string) ($user->external_id ?? '')) ?: null;
            $user->server_id = null;
            $user->external_id = null;
            $user->on_server = null;
            $user->save();
        }

        if (empty($user->jellyfin_server_id)) {
            $user->jellyfin_server_id = (int) $jellyDefault->id;
            $user->save();
        }
    }

    private function ensurePlexAsPrimary(MediaUser $user, Server $plex): ?string
    {
        $primary = !empty($user->server_id) ? Server::find((int) $user->server_id) : null;
        if ($primary !== null && $primary->type === 'plex') {
            return null;
        }

        $user->server_id = (int) $plex->id;
        $user->save();

        return 'Plex asignado como servicio principal.';
    }

    private function ensureJellyfinAsPrimary(MediaUser $user, Server $jelly): void
    {
        $ext = trim((string) ($user->jellyfin_external_id ?? ''));
        if ($ext === '') {
            $ext = trim((string) ($user->metaGet('jellyfin_external_id_last') ?? ''));
        }
        $user->server_id = (int) $jelly->id;
        if ($ext !== '') {
            $user->external_id = $ext;
        }
        $user->jellyfin_server_id = null;
        $user->jellyfin_external_id = null;
        $user->save();
    }

    /** @return array{success: bool, message: string, password?: string, username?: string} */
    private function ensureJellyfinProvisioned(MediaUser $user, Server $jelly, bool $asPrimary = false): array
    {
        if (!$asPrimary) {
            $user->jellyfin_server_id = (int) $jelly->id;
            $user->save();
        }

        $jf = new JellyfinService($jelly);
        $existingId = $asPrimary
            ? trim((string) ($user->external_id ?? ''))
            : trim((string) ($user->jellyfin_external_id ?? ''));
        if ($existingId === '') {
            $existingId = trim((string) ($user->metaGet('jellyfin_external_id_last') ?? ''));
        }

        if ($existingId !== '' && $jf->userExists($existingId)) {
            $jf->enableUser($existingId);
            if ($asPrimary) {
                $user->external_id = $existingId;
                $user->server_id = (int) $jelly->id;
            } else {
                $user->jellyfin_external_id = $existingId;
                $user->jellyfin_server_id = (int) $jelly->id;
            }
            $user->save();
            $pass = $this->provisioning->revealJellyfinPassword($user);
            $out = [
                'success' => true,
                'message' => 'Jellyfin reactivado (misma cuenta).',
                'username' => (string) $user->username,
            ];
            if ($pass !== null && $pass !== '') {
                $out['password'] = $pass;
            }

            return $out;
        }

        $savedExternal = $user->external_id;
        $savedServerId = $user->server_id;

        if (!$asPrimary) {
            $user->external_id = $existingId !== '' ? $existingId : null;
        }

        $existingPass = $this->provisioning->revealJellyfinPassword($user);
        $result = $this->provisioning->provision($user, $jelly, $existingPass);

        if (!$asPrimary) {
            $user->jellyfin_external_id = trim((string) ($user->external_id ?? '')) ?: null;
            $user->external_id = $savedExternal;
            $user->server_id = $savedServerId;
            $user->save();
        }

        return $result;
    }

    private function ensurePlexProvisioned(MediaUser $user, Server $plex): ?string
    {
        $result = $this->provisioning->provision($user, $plex);
        if (!empty($result['success'])) {
            return (string) ($result['message'] ?? 'Plex OK.');
        }

        return 'Plex: ' . (string) ($result['message'] ?? 'revisar invitación.');
    }

    private function disableJellyfinAccess(MediaUser $user): void
    {
        $state = $this->state($user);
        $server = $state['jellyfin_server'];
        if ($server === null) {
            $user->jellyfin_server_id = null;
            $user->jellyfin_external_id = null;
            $user->save();

            return;
        }

        $externalId = $this->jellyfinExternalId($user);
        if ($externalId !== '') {
            try {
                (new JellyfinService($server))->disableUser($externalId);
            } catch (\Throwable $e) {
                Logger::warning('disableJellyfinAccess failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        $primary = !empty($user->server_id) ? Server::find((int) $user->server_id) : null;
        if ($primary !== null && $primary->type === 'jellyfin') {
            $user->server_id = null;
            $user->external_id = null;
            $user->on_server = 0;
        }

        $user->jellyfin_server_id = null;
        if ($externalId !== '') {
            $user->metaSet('jellyfin_external_id_last', $externalId);
        }
        $user->jellyfin_external_id = null;
        $user->save();
    }

    private function disablePlexAccess(MediaUser $user): void
    {
        $primary = !empty($user->server_id) ? Server::find((int) $user->server_id) : null;
        if ($primary === null || $primary->type !== 'plex') {
            return;
        }

        // No tocar Jellyfin secundario al cortar solo Plex.
        $savedJfServer = $user->jellyfin_server_id;
        $savedJfExt = $user->jellyfin_external_id;
        $user->jellyfin_server_id = null;
        $user->save();

        try {
            $this->management->revokeServerAccess($user);
        } catch (\Throwable $e) {
            Logger::warning('disablePlexAccess revoke failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        $user->jellyfin_server_id = $savedJfServer;
        $user->jellyfin_external_id = $savedJfExt;
        $user->metaSet('plex_external_id_last', trim((string) ($user->external_id ?? '')) ?: null);

        if (empty($user->jellyfin_server_id)) {
            $user->server_id = null;
            $user->external_id = null;
            $user->on_server = 0;
        }
        $user->save();
    }
}
