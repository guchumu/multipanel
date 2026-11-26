<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MediaUser;
use App\Models\Server;
use App\Repositories\MediaUserRepository;
use App\Services\Media\JellyfinService;
use App\Services\Media\PlexService;
use Core\Logger;

/**
 * Provisiona (da de alta) un usuario en el servidor Plex/Jellyfin real,
 * en lugar de dejarlo solo como un registro en base de datos.
 */
final class MediaUserProvisioningService
{
    public function __construct(
        private MediaUserRepository $mediaUsers = new MediaUserRepository(),
        private PasswordService $passwords = new PasswordService(),
        private SecretCrypt $crypt = new SecretCrypt(),
    ) {
    }

    /** @return array{success: bool, message: string, status: string, password?: string, username?: string} */
    public function provision(MediaUser $user, Server $server, ?string $plainPassword = null): array
    {
        try {
            return match ($server->type) {
                'plex' => $this->provisionPlex($user, $server),
                'jellyfin' => $this->provisionJellyfin($user, $server, $plainPassword),
                default => ['success' => false, 'message' => 'Tipo de servidor no soportado.', 'status' => $user->status],
            };
        } catch (\Throwable $e) {
            Logger::error('Provisioning failed', ['user_id' => $user->id, 'server_id' => $server->id, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error al aprovisionar: ' . $e->getMessage(), 'status' => $user->status];
        }
    }

    /**
     * Genera un username usable en Jellyfin a partir del email (o base dada).
     */
    public function generateJellyfinUsername(string $emailOrBase, int $tenantId, ?int $excludeUserId = null): string
    {
        $base = strstr($emailOrBase, '@', true) ?: $emailOrBase;
        $base = strtolower((string) preg_replace('/[^a-zA-Z0-9._-]/', '', $base));
        if ($base === '' || strlen($base) < 3) {
            $base = 'user' . bin2hex(random_bytes(2));
        }
        $base = substr($base, 0, 24);

        $candidate = $base;
        for ($i = 0; $i < 12; $i++) {
            $dup = $this->mediaUsers->findDuplicate($tenantId, $candidate, null, $excludeUserId);
            if ($dup === null) {
                return $candidate;
            }
            $candidate = substr($base, 0, 20) . random_int(10, 99) . substr(bin2hex(random_bytes(1)), 0, 2);
        }

        return substr($base, 0, 16) . '_' . bin2hex(random_bytes(3));
    }

    public function storeJellyfinPassword(MediaUser $user, string $plainPassword): void
    {
        $this->mediaUsers->ensureJellyfinPasswordColumn();
        $user->jellyfin_password_encrypted = $this->crypt->encrypt($plainPassword);
        // También hash portal (si el cliente usa login del panel).
        $user->password = $this->passwords->hash($plainPassword);
        $user->save();
    }

    public function revealJellyfinPassword(MediaUser $user): ?string
    {
        $this->mediaUsers->ensureJellyfinPasswordColumn();
        $payload = $user->jellyfin_password_encrypted ?? null;
        if (!is_string($payload) || $payload === '') {
            return null;
        }

        return $this->crypt->decrypt($payload);
    }

    /**
     * Regenera o aplica una contraseña en Jellyfin.
     * Si el external_id es de Plex / inválido, busca o crea la cuenta Jellyfin.
     *
     * @return array{success: bool, message: string, username?: string, password?: string}
     */
    public function regenerateJellyfinPassword(MediaUser $user, Server $server, ?string $customPassword = null): array
    {
        if ($server->type !== 'jellyfin') {
            return ['success' => false, 'message' => 'Solo aplica a servidores Jellyfin.'];
        }

        $password = $customPassword !== null && trim($customPassword) !== ''
            ? trim($customPassword)
            : $this->passwords->generate(12);

        if (strlen($password) < 4) {
            return ['success' => false, 'message' => 'La contraseña debe tener al menos 4 caracteres.'];
        }

        $result = $this->provisionJellyfin($user, $server, $password);
        if (empty($result['success'])) {
            return [
                'success' => false,
                'message' => (string) ($result['message'] ?? 'No se pudo actualizar la contraseña en Jellyfin.'),
            ];
        }

        return [
            'success' => true,
            'message' => $customPassword !== null && trim((string) $customPassword) !== ''
                ? 'Contraseña aplicada en Jellyfin y guardada en el panel.'
                : 'Contraseña regenerada en Jellyfin y guardada en el panel.',
            'username' => (string) ($result['username'] ?? $user->username),
            'password' => (string) ($result['password'] ?? $password),
        ];
    }

    /** Texto listo para copiar/enviar al cliente. */
    public function credentialsShareText(MediaUser $user, Server $server, string $password): string
    {
        $lines = [
            'Acceso Jellyfin',
            'Servidor: ' . $server->name,
            'URL: ' . $server->fullUrl(),
            'Usuario: ' . $user->username,
            'Contraseña: ' . $password,
        ];

        return implode("\n", $lines);
    }

    /** @return array{success: bool, message: string, status: string} */
    private function provisionPlex(MediaUser $user, Server $server): array
    {
        $email = trim((string) ($user->email ?? ''));
        if ($email === '') {
            return ['success' => false, 'message' => 'Los usuarios Plex necesitan un email para ser invitados.', 'status' => $user->status];
        }

        $plex = new PlexService($server);

        // Si ya existe una relación de compartición (friend previo), solo hay que restaurar/asegurar acceso.
        $existingShare = $plex->findSharedServerFor($email, $user->username);
        if ($existingShare !== null) {
            $sections = $existingShare['library_section_ids'] !== [] ? $existingShare['library_section_ids'] : $plex->allLibrarySectionIds();
            $plex->updateSharedServerLibraries((int) $existingShare['id'], $sections);
            $user->metaSet('plex_shared_server_id', (int) $existingShare['id']);
            $user->metaSet('plex_library_section_ids', $sections);
            $user->status = 'active';
            $user->save();

            return ['success' => true, 'message' => 'El usuario ya era "friend" de Plex: acceso confirmado.', 'status' => 'active'];
        }

        $sectionIds = $plex->allLibrarySectionIds();
        if ($sectionIds === []) {
            return ['success' => false, 'message' => 'No se pudieron obtener las bibliotecas del servidor Plex (revisa la conexión).', 'status' => $user->status];
        }

        $ok = $plex->inviteUserByEmail($email, $sectionIds);
        if (!$ok) {
            return ['success' => false, 'message' => 'No se pudo enviar la invitación de Plex a ' . $email . '.', 'status' => $user->status];
        }

        $user->status = 'invited';
        $user->metaSet('plex_library_section_ids', $sectionIds);
        $user->save();

        return [
            'success' => true,
            'message' => "Invitación de Plex enviada a {$email}. Quedará activo en cuanto la acepte (se detecta automáticamente en la próxima sincronización).",
            'status' => 'invited',
        ];
    }

    /** @return array{success: bool, message: string, status: string, password?: string, username?: string} */
    private function provisionJellyfin(MediaUser $user, Server $server, ?string $plainPassword): array
    {
        $password = $plainPassword !== null && $plainPassword !== ''
            ? $plainPassword
            : $this->passwords->generate(12);

        $username = trim((string) ($user->username ?? ''));
        if ($username === '') {
            $username = $this->generateJellyfinUsername((string) ($user->email ?? 'user'), (int) $user->tenant_id, (int) $user->id);
            $user->username = $username;
            if (trim((string) ($user->display_name ?? '')) === '') {
                $user->display_name = $username;
            }
        }

        $jellyfin = new JellyfinService($server);
        $externalId = $this->resolveJellyfinExternalId($user, $jellyfin, $username);

        if ($externalId === '') {
            $created = $jellyfin->createUser($username, $password);
            $externalId = trim((string) ($created['Id'] ?? ''));

            if ($externalId === '') {
                // Puede existir ya en Jellyfin: reutilizar y actualizar contraseña.
                $existing = $jellyfin->findUserByName($username);
                if ($existing === null) {
                    // Username tipo Plex (email completo) a veces no sirve: probar local-part.
                    $alt = $this->jellyfinUsernameCandidates($user, $username);
                    foreach ($alt as $candidate) {
                        if ($candidate === $username) {
                            continue;
                        }
                        $existing = $jellyfin->findUserByName($candidate);
                        if ($existing !== null) {
                            $username = $candidate;
                            $user->username = $candidate;
                            break;
                        }
                    }
                }
                if ($existing === null) {
                    return [
                        'success' => false,
                        'message' => 'No se pudo crear el usuario en Jellyfin (revisa la conexión/API key o si el nombre ya existe).',
                        'status' => $user->status,
                    ];
                }
                $externalId = $existing['external_id'];
            }
        }

        if (!$jellyfin->updateUserPassword($externalId, $password)) {
            return [
                'success' => false,
                'message' => 'No se pudo actualizar la contraseña del usuario Jellyfin (ID: ' . substr($externalId, 0, 8) . '…).',
                'status' => $user->status,
            ];
        }

        $user->external_id = $externalId;
        $user->status = 'active';
        $user->on_server = 1;
        $this->storeJellyfinPassword($user, $password);

        return [
            'success' => true,
            'message' => "Usuario Jellyfin listo. Usuario: {$username} · Contraseña: {$password}",
            'status' => 'active',
            'username' => $username,
            'password' => $password,
        ];
    }

    /**
     * Valida el external_id contra Jellyfin. Si es un ID de Plex u otro basura
     * (caso típico: usuario Plex “pasado” a Jellyfin), busca por nombre.
     */
    private function resolveJellyfinExternalId(MediaUser $user, JellyfinService $jellyfin, string $username): string
    {
        $externalId = trim((string) ($user->external_id ?? ''));
        if ($externalId !== '' && $jellyfin->userExists($externalId)) {
            return $externalId;
        }

        // ID inválido / de otro servidor: no reutilizarlo.
        if ($externalId !== '') {
            Logger::warning('Jellyfin external_id inválido; se resolverá por nombre', [
                'user_id' => $user->id,
                'external_id' => substr($externalId, 0, 24),
            ]);
            $user->external_id = null;
        }

        foreach ($this->jellyfinUsernameCandidates($user, $username) as $candidate) {
            $existing = $jellyfin->findUserByName($candidate);
            if ($existing !== null) {
                if ($candidate !== $username) {
                    $user->username = $candidate;
                }

                return $existing['external_id'];
            }
        }

        return '';
    }

    /** @return list<string> */
    private function jellyfinUsernameCandidates(MediaUser $user, string $username): array
    {
        $out = [];
        $add = static function (string $v) use (&$out): void {
            $v = trim($v);
            if ($v === '' || in_array($v, $out, true)) {
                return;
            }
            $out[] = $v;
        };

        $add($username);
        $email = trim((string) ($user->email ?? ''));
        if ($email !== '') {
            $local = (string) (strstr($email, '@', true) ?: '');
            $add($local);
            $sanitized = strtolower((string) preg_replace('/[^a-zA-Z0-9._-]/', '', $local));
            $add($sanitized);
        }
        $add(trim((string) ($user->display_name ?? '')));

        return $out;
    }
}
