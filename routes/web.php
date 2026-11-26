<?php

declare(strict_types=1);

use App\Controllers\ActivityController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\ServerController;
use App\Controllers\MediaUserController;
use App\Controllers\AutomationController;
use App\Controllers\LogController;
use App\Controllers\SettingsController;
use App\Controllers\BillingController;
use App\Controllers\StatsController;
use App\Controllers\TicketController;
use App\Controllers\HelpController;
use App\Controllers\IntegrationController;
use App\Controllers\UpdaterController;
use App\Controllers\PluginController;
use App\Controllers\ImportController;
use App\Controllers\NotificationSettingsController;
use App\Controllers\PlaybackStopMessageController;
use App\Controllers\StreamLimitController;
use App\Controllers\TenantController;
use App\Controllers\StreamController;
use App\Controllers\DiagnosticsController;
use App\Controllers\BackupController;
use App\Controllers\DocsController;
use App\Controllers\OAuthController;
use App\Controllers\CustomerController;
use App\Controllers\WebhookController;
use App\Controllers\MessagingWebhookController;
use App\Controllers\RegistroController;
use App\Controllers\PrivacyController;
use App\Controllers\LocaleController;
use App\Controllers\MetricsController;
use App\Controllers\RoleController;
use App\Controllers\ApiKeyController;
use App\Controllers\InvoiceController;
use App\Controllers\SecurityController;
use App\Controllers\CronController;
use App\Controllers\PaymentLinkController;
use App\Controllers\PortalLoginLinkController;
use App\Controllers\SessionKillLinkController;
use App\Controllers\PeticionesController;
use App\Controllers\VideoTranscodePauseController;
use App\Controllers\VideoTranscodeAutoKillToggleController;
use App\Controllers\TranscodeActionLinkController;
use App\Controllers\Portal\PortalController;
use App\Controllers\Portal\PortalTicketController;
use App\Controllers\Portal\PortalPaymentController;
use App\Middleware\AuthMiddleware;
use App\Middleware\PortalAuthMiddleware;
use App\Middleware\CsrfMiddleware;
use Core\Application;

$router = Application::getInstance()->router();

// Public routes
$router->get('/', fn () => redirect('/dashboard'));
$router->get('/login', [AuthController::class, 'showLogin'], 'login');
$router->post('/login', [AuthController::class, 'login'], null, [CsrfMiddleware::class]);
$router->get('/auth/oauth/{provider}', [OAuthController::class, 'redirect'], 'oauth.redirect');
$router->get('/auth/oauth/{provider}/callback', [OAuthController::class, 'callback'], 'oauth.callback');
$router->get('/locale/{locale}', [LocaleController::class, 'switch'], 'locale.switch');
$router->get('/metrics', [MetricsController::class, 'index'], 'metrics');
$router->post('/logout', [AuthController::class, 'logout'], 'logout', [AuthMiddleware::class, CsrfMiddleware::class]);

// API docs (public)
$router->get('/api/docs', [DocsController::class, 'swagger'], 'docs.swagger');
$router->get('/api/docs/openapi.json', [DocsController::class, 'openapi'], 'docs.openapi');

// Short payment links (public redirect to Stripe checkout)
$router->get('/p/{code}', [PaymentLinkController::class, 'show'], 'payment_link.show');
$router->get('/u/{code}', [PortalLoginLinkController::class, 'enter'], 'portal.magic');
$router->get('/k/{code}', [SessionKillLinkController::class, 'kill'], 'session_kill.link');
$router->get('/t/{code}', [TranscodeActionLinkController::class, 'run'], 'transcode_action.link');
$router->get('/activity/public-thumb/{uuid}', [ActivityController::class, 'publicThumb'], 'activity.public_thumb');
$router->get('/activity/transcode-pause/{token}', [VideoTranscodePauseController::class, 'pause'], 'activity.transcode_pause');
$router->get('/activity/auto-kill-video-transcodes/{token}', [VideoTranscodeAutoKillToggleController::class, 'toggle'], 'activity.auto_kill_video_transcodes_token');

// Payment webhooks (public)
$router->post('/webhooks/payment/{gateway}', [PortalPaymentController::class, 'webhook']);
$router->post('/webhooks/telegram', [MessagingWebhookController::class, 'telegram']);
$router->post('/webhooks/telegram/{tenantId}', [MessagingWebhookController::class, 'telegram']);
$router->get('/webhooks/whatsapp', [MessagingWebhookController::class, 'whatsapp']);
$router->post('/webhooks/whatsapp', [MessagingWebhookController::class, 'whatsapp']);
$router->get('/webhooks/whatsapp/{tenantId}', [MessagingWebhookController::class, 'whatsapp']);
$router->post('/webhooks/whatsapp/{tenantId}', [MessagingWebhookController::class, 'whatsapp']);
$router->get('/registro', [RegistroController::class, 'store'], 'registro.store');
$router->post('/registro', [RegistroController::class, 'store'], 'registro.store.post');
// Alias compatibles con SERVEROLD/guarda-registro.php
$router->get('/guarda-registro', [RegistroController::class, 'store'], 'registro.guarda');
$router->post('/guarda-registro', [RegistroController::class, 'store'], 'registro.guarda.post');
$router->get('/guarda-registro.php', [RegistroController::class, 'store'], 'registro.guarda.php');
$router->post('/guarda-registro.php', [RegistroController::class, 'store'], 'registro.guarda.php.post');

// Cron HTTP (público, protegido por CRON_TOKEN)
$router->get('/cron/run', [CronController::class, 'run'], 'cron.run');
$router->get('/cron/run/{task}', [CronController::class, 'run'], 'cron.run.task');

// Portal (client self-service)
$router->get('/portal/login', [PortalController::class, 'showLogin'], 'portal.login');
$router->post('/portal/login', [PortalController::class, 'login'], null, [CsrfMiddleware::class]);
$router->post('/portal/login/send-password', [PortalController::class, 'sendPasswordTelegram'], 'portal.login.send_password', [CsrfMiddleware::class]);
$router->group(['prefix' => '/portal', 'middleware' => [PortalAuthMiddleware::class]], function ($router) {
    $router->get('', [PortalController::class, 'dashboard'], 'portal.dashboard');
    $router->post('/logout', [PortalController::class, 'logout'], 'portal.logout', [CsrfMiddleware::class]);
    $router->get('/subscription', [PortalController::class, 'subscription'], 'portal.subscription');
    $router->get('/profile', [PortalController::class, 'profile'], 'portal.profile');
    $router->post('/profile', [PortalController::class, 'updateProfile'], 'portal.profile.update', [CsrfMiddleware::class]);
    $router->post('/profile/password', [PortalController::class, 'changePassword'], 'portal.profile.password', [CsrfMiddleware::class]);
    $router->post('/profile/telegram', [PortalController::class, 'linkTelegram'], 'portal.profile.telegram', [CsrfMiddleware::class]);
    $router->post('/profile/telegram/unlink', [PortalController::class, 'unlinkTelegram'], 'portal.profile.telegram.unlink', [CsrfMiddleware::class]);
    $router->post('/profile/whatsapp', [PortalController::class, 'saveWhatsApp'], 'portal.profile.whatsapp', [CsrfMiddleware::class]);
    $router->get('/peticiones', [PortalController::class, 'peticiones'], 'portal.peticiones');
    $router->post('/peticiones', [PortalController::class, 'storePeticion'], 'portal.peticiones.store', [CsrfMiddleware::class]);
    $router->post('/payment/checkout', [PortalPaymentController::class, 'checkout'], 'portal.payment.checkout', [CsrfMiddleware::class]);
    $router->post('/payment/renew', [PortalPaymentController::class, 'renew'], 'portal.payment.renew', [CsrfMiddleware::class]);
    $router->get('/payment/success', [PortalPaymentController::class, 'success'], 'portal.payment.success');
    $router->get('/payment/cancel', [PortalPaymentController::class, 'cancel'], 'portal.payment.cancel');
    // Portal tickets
    $router->get('/tickets', [PortalTicketController::class, 'index'], 'portal.tickets');
    $router->get('/tickets/create', [PortalTicketController::class, 'create'], 'portal.tickets.create');
    $router->post('/tickets', [PortalTicketController::class, 'store'], 'portal.tickets.store', [CsrfMiddleware::class]);
    $router->get('/tickets/{uuid}', [PortalTicketController::class, 'show'], 'portal.tickets.show');
    $router->post('/tickets/{uuid}/reply', [PortalTicketController::class, 'reply'], 'portal.tickets.reply', [CsrfMiddleware::class]);
});

// Admin protected routes
$router->group(['middleware' => [AuthMiddleware::class]], function ($router) {
    $router->get('/dashboard', [DashboardController::class, 'index'], 'dashboard');
    $router->post('/dashboard/quick-invite', [DashboardController::class, 'quickInvite'], 'dashboard.quick_invite', [CsrfMiddleware::class]);

    // Live activity
    $router->get('/activity', [ActivityController::class, 'index'], 'activity.index');
    $router->get('/activity/api', [ActivityController::class, 'api'], 'activity.api');
    $router->get('/activity/thumb/{uuid}', [ActivityController::class, 'thumb'], 'activity.thumb');
    $router->get('/activity/thumbs-debug', [ActivityController::class, 'thumbsDebug'], 'activity.thumbs_debug');
    $router->post('/activity/kill', [ActivityController::class, 'kill'], 'activity.kill', [CsrfMiddleware::class]);
    $router->post('/activity/kill-video-transcodes', [ActivityController::class, 'killVideoTranscodes'], 'activity.kill_video_transcodes', [CsrfMiddleware::class]);
    $router->post('/activity/auto-kill-video-transcodes', [ActivityController::class, 'setAutoKillVideoTranscodes'], 'activity.auto_kill_video_transcodes', [CsrfMiddleware::class]);
    $router->post('/activity/video-transcode-grace', [ActivityController::class, 'setVideoTranscodeGraceSeconds'], 'activity.video_transcode_grace', [CsrfMiddleware::class]);
    $router->post('/activity/session-kind', [ActivityController::class, 'sessionKind'], 'activity.session_kind', [CsrfMiddleware::class]);

    // Servers
    $router->get('/servers', [ServerController::class, 'index'], 'servers.index');
    $router->get('/servers/load', [ServerController::class, 'loadApi'], 'servers.load');
    $router->post('/servers/sync-all', [ServerController::class, 'syncAll'], 'servers.sync_all', [CsrfMiddleware::class]);
    $router->get('/servers/create', [ServerController::class, 'create'], 'servers.create');
    $router->post('/servers/discover/plex', [ServerController::class, 'discoverPlex'], 'servers.discover.plex', [CsrfMiddleware::class]);
    $router->post('/servers/discover/jellyfin', [ServerController::class, 'discoverJellyfin'], 'servers.discover.jellyfin', [CsrfMiddleware::class]);
    $router->post('/servers', [ServerController::class, 'store'], 'servers.store', [CsrfMiddleware::class]);
    // Bibliotecas vinculadas (mismo nombre entre servidores) — antes de {uuid}
    $router->post('/servers/libraries/linked/scan', [ServerController::class, 'scanLinkedLibraries'], 'servers.libraries.linked_scan', [CsrfMiddleware::class]);
    $router->post('/servers/libraries/linked/scan/{groupKey}', [ServerController::class, 'scanLinkedLibraryGroup'], 'servers.libraries.linked_scan_group', [CsrfMiddleware::class]);
    $router->post('/servers/libraries/scan-all-servers', [ServerController::class, 'scanAllLibrariesAllServers'], 'servers.libraries.scan_all_servers', [CsrfMiddleware::class]);
    $router->post('/servers/libraries/empty-trash-all', [ServerController::class, 'emptyTrashAllServers'], 'servers.libraries.empty_trash_all_servers', [CsrfMiddleware::class]);
    $router->get('/servers/{uuid}/edit', [ServerController::class, 'edit'], 'servers.edit');
    $router->put('/servers/{uuid}', [ServerController::class, 'update'], 'servers.update', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/token/login', [ServerController::class, 'refreshTokenLogin'], 'servers.token.login', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/token/pin/start', [ServerController::class, 'plexPinStart'], 'servers.token.pin_start', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/token/pin/poll', [ServerController::class, 'plexPinPoll'], 'servers.token.pin_poll', [CsrfMiddleware::class]);
    $router->get('/servers/{uuid}', [ServerController::class, 'show'], 'servers.show');
    $router->post('/servers/{uuid}/sync', [ServerController::class, 'sync'], 'servers.sync', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/libraries/scan-all', [ServerController::class, 'scanAllLibraries'], 'servers.libraries.scan_all', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/libraries/{externalId}/scan', [ServerController::class, 'scanLibrary'], 'servers.libraries.scan', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/libraries/empty-trash', [ServerController::class, 'emptyTrashAllLibraries'], 'servers.libraries.empty_trash_all', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/libraries/{externalId}/empty-trash', [ServerController::class, 'emptyTrashLibrary'], 'servers.libraries.empty_trash', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/default', [ServerController::class, 'setDefault'], 'servers.default', [CsrfMiddleware::class]);
    $router->post('/servers/{uuid}/test', [ServerController::class, 'test'], 'servers.test', [CsrfMiddleware::class]);
    $router->get('/servers/{uuid}/debug', [ServerController::class, 'debug'], 'servers.debug');
    $router->delete('/servers/{uuid}', [ServerController::class, 'destroy'], 'servers.destroy', [CsrfMiddleware::class]);

    // Media Users
    $router->get('/media-users', [MediaUserController::class, 'index'], 'media_users.index');
    $router->get('/media-users/activity', [MediaUserController::class, 'activity'], 'media_users.activity');
    $router->get('/media-users/recent', [MediaUserController::class, 'recent'], 'media_users.recent');
    $router->get('/media-users/duplicates', [MediaUserController::class, 'duplicates'], 'media_users.duplicates');
    $router->post('/media-users/duplicates/merge', [MediaUserController::class, 'mergeDuplicates'], 'media_users.duplicates.merge', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/merge-with', [MediaUserController::class, 'mergeWith'], 'media_users.merge_with', [CsrfMiddleware::class]);
    $router->get('/media-users/stream-violations', [StreamLimitController::class, 'violations'], 'media_users.stream_violations');
    $router->get('/media-users/cut-logs', [StreamLimitController::class, 'cutLogs'], 'media_users.cut_logs');
    $router->get('/media-users/expiring', [MediaUserController::class, 'expiring'], 'media_users.expiring');
    $router->get('/media-users/expired-outreach', static function (\Core\Request $request) {
        $serverId = $request->input('server_id');
        $query = 'bucket=d180' . ($serverId ? '&server_id=' . (int) $serverId : '');

        return \Core\Response::redirect('/media-users/expiring?' . $query);
    }, 'media_users.expired_outreach');
    $router->get('/media-users/estimacion', [MediaUserController::class, 'estimacion'], 'media_users.estimacion');
    $router->post('/media-users/expiring/broadcast', [MediaUserController::class, 'expiringBroadcast'], 'media_users.expiring.broadcast', [CsrfMiddleware::class]);
    $router->post('/media-users/expiring/bulk-renew', [MediaUserController::class, 'expiringBulkRenew'], 'media_users.expiring.bulk_renew', [CsrfMiddleware::class]);
    $router->post('/media-users/expiring/bulk-suspend', [MediaUserController::class, 'expiringBulkSuspend'], 'media_users.expiring.bulk_suspend', [CsrfMiddleware::class]);
    $router->post('/media-users/expiring/bulk-reengage', [MediaUserController::class, 'expiringBulkReengage'], 'media_users.expiring.bulk_reengage', [CsrfMiddleware::class]);
    $router->get('/media-users/broadcast', [MediaUserController::class, 'broadcastForm'], 'media_users.broadcast');
    $router->post('/media-users/broadcast', [MediaUserController::class, 'broadcastSend'], 'media_users.broadcast.send', [CsrfMiddleware::class]);
    $router->get('/media-users/limpieza', [MediaUserController::class, 'cleanupHub'], 'media_users.limpieza');
    $router->post('/media-users/limpieza/wipe', [MediaUserController::class, 'wipeAll'], 'media_users.wipe_all', [CsrfMiddleware::class]);
    $router->post('/media-users/limpieza/portal-password', [MediaUserController::class, 'setPortalDefaultPasswords'], 'media_users.portal_password', [CsrfMiddleware::class]);
    // IPTV cleanup UI ocultada (pruebas); reactivar si se necesita.
    // $router->get('/media-users/cleanup-iptv', [MediaUserController::class, 'cleanupIptv'], 'media_users.cleanup_iptv');
    // $router->post('/media-users/cleanup-iptv', [MediaUserController::class, 'cleanupIptvApply'], 'media_users.cleanup_iptv.apply', [CsrfMiddleware::class]);
    $router->get('/media-users/search', [MediaUserController::class, 'search'], 'media_users.search');
    $router->post('/media-users/sync-membership', [MediaUserController::class, 'syncMembershipAll'], 'media_users.sync_membership_all', [CsrfMiddleware::class]);
    $router->post('/media-users/soft-delete-off-server', [MediaUserController::class, 'softDeleteOffServer'], 'media_users.soft_delete_off_server', [CsrfMiddleware::class]);
    $router->post('/media-users/bulk-action', [MediaUserController::class, 'bulkAction'], 'media_users.bulk_action', [CsrfMiddleware::class]);
    $router->get('/media-users/revisar', [MediaUserController::class, 'review'], 'media_users.review');
    $router->post('/media-users/revisar', [MediaUserController::class, 'reviewAction'], 'media_users.review.action', [CsrfMiddleware::class]);
    $router->get('/media-users/plex-vs-panel', [MediaUserController::class, 'serverDiff'], 'media_users.server_diff');
    $router->get('/media-users/bulk', [MediaUserController::class, 'bulkCreate'], 'media_users.bulk');
    $router->post('/media-users/bulk', [MediaUserController::class, 'bulkStore'], 'media_users.bulk.store', [CsrfMiddleware::class]);
    $router->get('/media-users/create', [MediaUserController::class, 'create'], 'media_users.create');
    $router->post('/media-users', [MediaUserController::class, 'store'], 'media_users.store', [CsrfMiddleware::class]);
    $router->get('/media-users/{uuid}', [MediaUserController::class, 'show'], 'media_users.show');
    $router->post('/media-users/{uuid}/suspend', [MediaUserController::class, 'suspend'], 'media_users.suspend', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/activate', [MediaUserController::class, 'activate'], 'media_users.activate', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/expire', [MediaUserController::class, 'expire'], 'media_users.expire', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/remove-and-delete', [MediaUserController::class, 'removeAndDelete'], 'media_users.remove_and_delete', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/expires', [MediaUserController::class, 'updateExpires'], 'media_users.expires', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/discover-identity', [MediaUserController::class, 'discoverIdentity'], 'media_users.discover_identity', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/add-days', [MediaUserController::class, 'addDays'], 'media_users.add_days', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/reengage', [MediaUserController::class, 'reengageInvite'], 'media_users.reengage', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/reengage-trial', [MediaUserController::class, 'reengageTrial'], 'media_users.reengage_trial', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/notes', [MediaUserController::class, 'updateNotes'], 'media_users.notes', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/profile', [MediaUserController::class, 'updateProfile'], 'media_users.profile', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/send-message', [MediaUserController::class, 'sendMessage'], 'media_users.send_message', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/messages/{id}/retry', [MediaUserController::class, 'retryMessage'], 'media_users.messages.retry', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/remove-server', [MediaUserController::class, 'removeFromServer'], 'media_users.remove_server', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/sync-membership', [MediaUserController::class, 'syncMembership'], 'media_users.sync_membership', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/telegram', [MediaUserController::class, 'updateTelegram'], 'media_users.telegram', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/whatsapp', [MediaUserController::class, 'updateWhatsapp'], 'media_users.whatsapp', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/access', [MediaUserController::class, 'updateAccess'], 'media_users.access', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/jellyfin-password/regenerate', [MediaUserController::class, 'regenerateJellyfinPassword'], 'media_users.jellyfin_password.regenerate', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/jellyfin-credentials/send', [MediaUserController::class, 'sendJellyfinCredentials'], 'media_users.jellyfin_credentials.send', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/stripe-checkout', [MediaUserController::class, 'stripeCheckout'], 'media_users.stripe_checkout', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/portal-link', [MediaUserController::class, 'createPortalLink'], 'media_users.portal_link', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/portal-link/revoke', [MediaUserController::class, 'revokePortalLink'], 'media_users.portal_link.revoke', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/portal-link/send', [MediaUserController::class, 'sendPortalLink'], 'media_users.portal_link.send', [CsrfMiddleware::class]);
    $router->post('/media-users/{uuid}/endpoints/{id}/kind', [MediaUserController::class, 'setEndpointKind'], 'media_users.endpoints.kind', [CsrfMiddleware::class]);
    $router->get('/media-users/{uuid}/playback-history', [MediaUserController::class, 'playbackHistory'], 'media_users.playback_history');
    $router->get('/media-users/{uuid}/messages', [MediaUserController::class, 'messages'], 'media_users.messages');
    $router->delete('/media-users/{uuid}', [MediaUserController::class, 'destroy'], 'media_users.destroy', [CsrfMiddleware::class]);

    // Stats
    $router->get('/stats', [StatsController::class, 'index'], 'stats.index');
    $router->get('/stats/api', [StatsController::class, 'api'], 'stats.api');
    $router->get('/stats/export', [StatsController::class, 'export'], 'stats.export');

    // Tickets
    $router->get('/tickets', [TicketController::class, 'index'], 'tickets.index');
    $router->post('/tickets', [TicketController::class, 'store'], 'tickets.store', [CsrfMiddleware::class]);
    $router->get('/tickets/{uuid}', [TicketController::class, 'show'], 'tickets.show');
    $router->post('/tickets/{uuid}/reply', [TicketController::class, 'reply'], 'tickets.reply', [CsrfMiddleware::class]);
    $router->post('/tickets/{uuid}/close', [TicketController::class, 'close'], 'tickets.close', [CsrfMiddleware::class]);

    // Guías internas
    $router->get('/help/atencion-cliente', [HelpController::class, 'atencionCliente'], 'help.atencion_cliente');

    // Integrations
    $router->get('/integrations', [IntegrationController::class, 'index'], 'integrations.index');
    $router->post('/integrations', [IntegrationController::class, 'store'], 'integrations.store', [CsrfMiddleware::class]);
    $router->post('/integrations/{id}/test', [IntegrationController::class, 'test'], 'integrations.test', [CsrfMiddleware::class]);
    $router->get('/integrations/{id}/stats', [IntegrationController::class, 'stats'], 'integrations.stats');
    $router->delete('/integrations/{id}', [IntegrationController::class, 'destroy'], 'integrations.destroy', [CsrfMiddleware::class]);

    // Automation
    $router->get('/automation', [AutomationController::class, 'index'], 'automation.index');
    $router->get('/automation/create', [AutomationController::class, 'create'], 'automation.create');
    $router->post('/automation', [AutomationController::class, 'store'], 'automation.store', [CsrfMiddleware::class]);
    $router->post('/automation/run', [AutomationController::class, 'run'], 'automation.run', [CsrfMiddleware::class]);
    $router->post('/automation/{id}/toggle', [AutomationController::class, 'toggle'], 'automation.toggle', [CsrfMiddleware::class]);
    $router->delete('/automation/{id}', [AutomationController::class, 'destroy'], 'automation.destroy', [CsrfMiddleware::class]);

    // Logs
    $router->get('/logs', [LogController::class, 'index'], 'logs.index');
    $router->get('/logs/export', [LogController::class, 'export'], 'logs.export');

    // Settings
    $router->get('/settings', [SettingsController::class, 'index'], 'settings.index');
    $router->post('/settings', [SettingsController::class, 'update'], 'settings.update', [CsrfMiddleware::class]);
    $router->post('/settings/telegram/test', [SettingsController::class, 'testTelegram'], 'settings.telegram.test', [CsrfMiddleware::class]);
    $router->post('/settings/ntfy/test', [SettingsController::class, 'testNtfy'], 'settings.ntfy.test', [CsrfMiddleware::class]);
    $router->post('/settings/telegram/webhook', [SettingsController::class, 'activateTelegramWebhook'], 'settings.telegram.webhook', [CsrfMiddleware::class]);
    $router->post('/settings/whatsapp/test', [SettingsController::class, 'testWhatsApp'], 'settings.whatsapp.test', [CsrfMiddleware::class]);
    $router->post('/settings/peticiones/test', [SettingsController::class, 'testPeticionesDb'], 'settings.peticiones.test', [CsrfMiddleware::class]);
    $router->post('/settings/stripe/test', [SettingsController::class, 'testStripe'], 'settings.stripe.test', [CsrfMiddleware::class]);
    $router->post('/settings/billing', [SettingsController::class, 'updateBilling'], 'settings.billing.update', [CsrfMiddleware::class]);
    $router->post('/settings/2fa/enable', [SettingsController::class, 'enable2fa'], 'settings.2fa.enable', [CsrfMiddleware::class]);
    $router->post('/settings/2fa/confirm', [SettingsController::class, 'confirm2fa'], 'settings.2fa.confirm', [CsrfMiddleware::class]);
    $router->get('/settings/notifications', [NotificationSettingsController::class, 'index'], 'settings.notifications');
    $router->post('/settings/notifications', [NotificationSettingsController::class, 'update'], 'settings.notifications.update', [CsrfMiddleware::class]);
    $router->post('/settings/notifications/test', [NotificationSettingsController::class, 'test'], 'settings.notifications.test', [CsrfMiddleware::class]);
    $router->post('/settings/notifications/reengage', [NotificationSettingsController::class, 'updateReengage'], 'settings.notifications.reengage', [CsrfMiddleware::class]);
    $router->post('/settings/notifications/reengage/test', [NotificationSettingsController::class, 'testReengage'], 'settings.notifications.reengage_test', [CsrfMiddleware::class]);
    $router->get('/settings/stop-messages', [PlaybackStopMessageController::class, 'index'], 'settings.stop_messages');
    $router->post('/settings/stop-messages', [PlaybackStopMessageController::class, 'store'], 'settings.stop_messages.store', [CsrfMiddleware::class]);
    $router->post('/settings/stop-messages/video-transcode', [PlaybackStopMessageController::class, 'updateVideoTranscodeMessage'], 'settings.stop_messages.video_transcode', [CsrfMiddleware::class]);
    $router->post('/settings/stop-messages/video-transcode/test', [PlaybackStopMessageController::class, 'testVideoTranscodeMessage'], 'settings.stop_messages.video_transcode_test', [CsrfMiddleware::class]);
    $router->put('/settings/stop-messages/{id}', [PlaybackStopMessageController::class, 'update'], 'settings.stop_messages.update', [CsrfMiddleware::class]);
    $router->post('/settings/stop-messages/{id}/default', [PlaybackStopMessageController::class, 'setDefault'], 'settings.stop_messages.default', [CsrfMiddleware::class]);
    $router->post('/settings/stop-messages/{id}/test', [PlaybackStopMessageController::class, 'test'], 'settings.stop_messages.test', [CsrfMiddleware::class]);
    $router->delete('/settings/stop-messages/{id}', [PlaybackStopMessageController::class, 'destroy'], 'settings.stop_messages.destroy', [CsrfMiddleware::class]);
    $router->get('/settings/stream-limits', [StreamLimitController::class, 'settings'], 'settings.stream_limits');
    $router->post('/settings/stream-limits', [StreamLimitController::class, 'updateSettings'], 'settings.stream_limits.update', [CsrfMiddleware::class]);

    // Billing
    $router->get('/billing', [BillingController::class, 'index'], 'billing.index');
    $router->post('/billing/plans', [BillingController::class, 'createPlan'], 'billing.plans.store', [CsrfMiddleware::class]);
    $router->post('/billing/subscriptions/{id}/pay', [BillingController::class, 'markPaid'], 'billing.pay', [CsrfMiddleware::class]);

    // CRM Customers
    $router->get('/customers', [CustomerController::class, 'index'], 'customers.index');
    $router->get('/customers/create', [CustomerController::class, 'create'], 'customers.create');
    $router->post('/customers', [CustomerController::class, 'store'], 'customers.store', [CsrfMiddleware::class]);
    $router->get('/customers/{uuid}', [CustomerController::class, 'show'], 'customers.show');
    $router->put('/customers/{uuid}', [CustomerController::class, 'update'], 'customers.update', [CsrfMiddleware::class]);

    // Webhooks
    $router->get('/webhooks', [WebhookController::class, 'index'], 'webhooks.index');
    $router->post('/webhooks', [WebhookController::class, 'store'], 'webhooks.store', [CsrfMiddleware::class]);
    $router->post('/webhooks/{id}/test', [WebhookController::class, 'test'], 'webhooks.test', [CsrfMiddleware::class]);
    $router->delete('/webhooks/{id}', [WebhookController::class, 'destroy'], 'webhooks.destroy', [CsrfMiddleware::class]);

    // Privacy / GDPR
    $router->get('/privacy', [PrivacyController::class, 'index'], 'privacy.index');
    $router->post('/privacy/export', [PrivacyController::class, 'export'], 'privacy.export', [CsrfMiddleware::class]);
    $router->post('/privacy/delete', [PrivacyController::class, 'delete'], 'privacy.delete', [CsrfMiddleware::class]);
    $router->get('/privacy/{id}/download', [PrivacyController::class, 'download'], 'privacy.download');

    // Invoices
    $router->get('/invoices', [InvoiceController::class, 'index'], 'invoices.index');
    $router->get('/invoices/{id}', [InvoiceController::class, 'show'], 'invoices.show');
    $router->get('/invoices/{id}/download', [InvoiceController::class, 'download'], 'invoices.download');

    // Roles & API Keys
    $router->get('/roles', [RoleController::class, 'index'], 'roles.index');
    $router->get('/roles/{id}/edit', [RoleController::class, 'edit'], 'roles.edit');
    $router->put('/roles/{id}', [RoleController::class, 'update'], 'roles.update', [CsrfMiddleware::class]);
    $router->get('/api-keys', [ApiKeyController::class, 'index'], 'api_keys.index');
    $router->post('/api-keys', [ApiKeyController::class, 'store'], 'api_keys.store', [CsrfMiddleware::class]);
    $router->delete('/api-keys/{id}', [ApiKeyController::class, 'destroy'], 'api_keys.destroy', [CsrfMiddleware::class]);

    // Security
    $router->get('/security', [SecurityController::class, 'index'], 'security.index');
    $router->post('/security/block', [SecurityController::class, 'block'], 'security.block', [CsrfMiddleware::class]);
    $router->post('/security/{id}/unblock', [SecurityController::class, 'unblock'], 'security.unblock', [CsrfMiddleware::class]);

    // Updater
    $router->get('/updater', [UpdaterController::class, 'index'], 'updater.index');
    $router->post('/updater/run', [UpdaterController::class, 'run'], 'updater.run', [CsrfMiddleware::class]);

    // Plugins
    $router->get('/plugins', [PluginController::class, 'index'], 'plugins.index');
    $router->post('/plugins/{slug}/install', [PluginController::class, 'install'], 'plugins.install', [CsrfMiddleware::class]);
    $router->post('/plugins/{slug}/deactivate', [PluginController::class, 'deactivate'], 'plugins.deactivate', [CsrfMiddleware::class]);

    // Import/Export
    $router->get('/import', [ImportController::class, 'show'], 'import.index');
    $router->post('/import', [ImportController::class, 'upload'], 'import.upload', [CsrfMiddleware::class]);
    $router->post('/import/series-clientes', [ImportController::class, 'syncSeriesClientes'], 'import.series_clientes', [CsrfMiddleware::class]);
    $router->get('/import/template', [ImportController::class, 'template'], 'import.template');

    // Peticiones (BD remota legacy)
    $router->get('/peticiones', [PeticionesController::class, 'index'], 'peticiones.index');
    $router->post('/peticiones/action', [PeticionesController::class, 'action'], 'peticiones.action', [CsrfMiddleware::class]);

    // Multi-tenant
    $router->get('/tenants', [TenantController::class, 'index'], 'tenants.index');
    $router->post('/tenants/{id}/switch', [TenantController::class, 'switch'], 'tenants.switch', [CsrfMiddleware::class]);

    // Real-time SSE
    $router->get('/stream/events', [StreamController::class, 'events'], 'stream.events');

    // Backups
    $router->get('/backups', [BackupController::class, 'index'], 'backups.index');
    $router->post('/backups', [BackupController::class, 'create'], 'backups.create', [CsrfMiddleware::class]);
    $router->post('/backups/incremental', [BackupController::class, 'incremental'], 'backups.incremental', [CsrfMiddleware::class]);
    $router->get('/backups/{id}/download', [BackupController::class, 'download'], 'backups.download');
    $router->delete('/backups/{id}', [BackupController::class, 'destroy'], 'backups.destroy', [CsrfMiddleware::class]);

    // Diagnostics & License
    $router->get('/diagnostics', [DiagnosticsController::class, 'index'], 'diagnostics.index');
    $router->get('/diagnostics/run', [DiagnosticsController::class, 'run'], 'diagnostics.run');
    $router->post('/diagnostics/license', [DiagnosticsController::class, 'license'], 'diagnostics.license', [CsrfMiddleware::class]);
});
