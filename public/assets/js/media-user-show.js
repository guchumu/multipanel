(function () {
    const uuid = window.MEDIA_USER_UUID;
    let whatsappPhone = window.MEDIA_USER_WHATSAPP || '';
    const csrf = document.querySelector('meta[name=csrf-token]')?.content || '';

    function waLink(text) {
        const phone = (whatsappPhone || '').replace(/\D+/g, '');
        const base = phone ? `https://wa.me/${phone}` : 'https://wa.me/';
        return `${base}?text=${encodeURIComponent(text)}`;
    }

    async function post(url, body = {}) {
        const token = document.querySelector('meta[name=csrf-token]')?.content || csrf || '';
        if (!token) {
            return { success: false, message: 'No hay token CSRF. Recarga la página (F5).', __httpOk: false, __status: 0 };
        }
        const payload = { ...body, _token: token };
        const res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Csrf-Token': token,
            },
            body: JSON.stringify(payload),
        });
        const data = await res.json().catch(() => ({}));
        data.__httpOk = res.ok;
        data.__status = res.status;
        return data;
    }

    function toast(msg) {
        const text = (typeof msg === 'string' && msg.trim() !== '')
            ? msg
            : 'Operación completada.';
        alert(text);
    }

    function responseMessage(data, fallbackOk, fallbackFail) {
        if (typeof data?.message === 'string' && data.message.trim() !== '') {
            return data.message;
        }
        if (typeof data?.error === 'string' && data.error.trim() !== '') {
            return data.error;
        }
        return data?.success === false ? fallbackFail : fallbackOk;
    }

    document.getElementById('telegramChatId')?.addEventListener('change', async (e) => {
        try {
            const data = await post(`/media-users/${uuid}/telegram`, { telegram_chat_id: e.target.value });
            if (data.success === false) throw new Error(data.message || 'Error');
            toast('Telegram guardado');
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('whatsappPhone')?.addEventListener('change', async (e) => {
        try {
            const data = await post(`/media-users/${uuid}/whatsapp`, { whatsapp_phone: e.target.value });
            if (data.success === false) throw new Error(data.message || 'Error');
            whatsappPhone = data.whatsapp_phone || '';
            e.target.value = whatsappPhone;
            toast('WhatsApp guardado');
        } catch (err) {
            toast(err.message);
        }
    });

    const expiresInput = document.getElementById('expiresAt');
    if (expiresInput) {
        expiresInput.dataset.savedValue = expiresInput.value;
        let expiresTimer = null;

        function isFutureOrToday(dateStr) {
            if (!dateStr) return false;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const d = new Date(`${dateStr}T00:00:00`);
            return !Number.isNaN(d.getTime()) && d >= today;
        }

        function resolveExpiresSaveConfirm(dbStatus, newVal, savedVal) {
            if (newVal === '' && savedVal !== '') {
                if (!confirm('¿Quitar la fecha?\n\nVacío = sin caducidad (el panel no programará avisos por vencimiento).')) {
                    return { proceed: false, reactivate: false };
                }
            }
            let reactivate = false;
            const inactive = dbStatus === 'expired' || dbStatus === 'suspended';
            const canReactivate = inactive && (newVal === '' || isFutureOrToday(newVal));
            if (canReactivate) {
                const msg = newVal === ''
                    ? '¿Reactivar también el acceso en Plex/Jellyfin?\n\n· Aceptar: guarda sin caducidad y restaura el acceso\n· Cancelar: solo guarda, sin reactivar'
                    : '¿Reactivar también el acceso en Plex/Jellyfin?\n\n· Aceptar: guarda la fecha y restaura el acceso (puede activar avisos automáticos)\n· Cancelar: solo guarda la fecha, sin reactivar';
                reactivate = confirm(msg);
            }
            return { proceed: true, reactivate };
        }

        const saveExpires = async () => {
            const savedVal = expiresInput.dataset.savedValue ?? '';
            const newVal = expiresInput.value;
            if (newVal === savedVal) {
                expiresInput.classList.remove('is-saving-expires');
                return;
            }
            const confirmResult = resolveExpiresSaveConfirm(expiresInput.dataset.dbStatus || '', newVal, savedVal);
            if (!confirmResult.proceed) {
                expiresInput.value = savedVal;
                expiresInput.classList.remove('is-saving-expires');
                return;
            }
            expiresInput.classList.add('is-saving-expires');
            expiresInput.disabled = true;
            try {
                const data = await post(`/media-users/${uuid}/expires`, {
                    expires_at: newVal,
                    reactivate: confirmResult.reactivate,
                });
                if (data.success === false) throw new Error(data.message || 'Error');
                const stored = data.expires_date || newVal;
                expiresInput.value = stored;
                expiresInput.dataset.savedValue = stored;
                if (data.status) {
                    expiresInput.dataset.dbStatus = data.status;
                }
                expiresInput.classList.remove('is-saving-expires');
                expiresInput.classList.add('is-saved-expires');
                toast(data.message || (data.reactivated ? 'Fecha guardada · acceso reactivado' : 'Fecha guardada'));
                if (data.reactivated) {
                    setTimeout(() => location.reload(), 600);
                } else {
                    setTimeout(() => expiresInput.classList.remove('is-saved-expires'), 2500);
                }
            } catch (err) {
                expiresInput.value = savedVal;
                toast(err.message);
            } finally {
                expiresInput.disabled = false;
                expiresInput.classList.remove('is-saving-expires');
            }
        };
        expiresInput.addEventListener('change', () => {
            clearTimeout(expiresTimer);
            expiresInput.classList.add('is-saving-expires');
            expiresTimer = setTimeout(saveExpires, 1500);
        });
        expiresInput.addEventListener('focusout', () => {
            if (expiresTimer) {
                clearTimeout(expiresTimer);
                expiresTimer = null;
                saveExpires();
            }
        });
    }

    document.getElementById('userNotes')?.addEventListener('change', async (e) => {
        try {
            const data = await post(`/media-users/${uuid}/notes`, { notes: e.target.value });
            if (data.success === false) throw new Error(data.message || 'Error');
            toast('Notas guardadas');
        } catch (err) {
            toast(err.message);
        }
    });

    let addDaysInFlight = false;
    document.querySelectorAll('.btn-add-days').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const days = Number(btn.dataset.days);
            if (!Number.isFinite(days) || days < 1 || addDaysInFlight) return;
            const before = btn.dataset.expiresBefore || document.getElementById('expiresAt')?.value || 'sin fecha';
            const after = btn.dataset.expiresAfter || '(calcular en servidor)';
            if (!confirm(`¿Sumar ${days} días?\n\nFecha actual: ${before || 'sin fecha'}\nNueva fecha: ${after}\n\n(Se suman sobre la caducidad actual; si ya estaba caducado, se parte de hoy.)`)) {
                return;
            }
            addDaysInFlight = true;
            btn.disabled = true;
            try {
                const data = await post(`/media-users/${uuid}/add-days`, { days });
                if (data.success === false) throw new Error(data.message || 'Error');
                if (data.expires_at || data.expires_date) {
                    document.getElementById('expiresAt').value = data.expires_date || data.expires_at.substring(0, 10);
                }
                toast(data.message || 'Días añadidos');
                setTimeout(() => location.reload(), 600);
            } catch (err) {
                toast(err.message);
                addDaysInFlight = false;
                btn.disabled = false;
            }
        });
    });

    document.getElementById('btnSaveProfile')?.addEventListener('click', async () => {
        try {
            const homeRaw = (document.getElementById('editMaxHomeStreams')?.value || '').trim();
            const awayRaw = (document.getElementById('editMaxAwayStreams')?.value || '').trim();
            const payload = {
                username: document.getElementById('editUsername')?.value || '',
                display_name: document.getElementById('editDisplayName')?.value || '',
                email: document.getElementById('editEmail')?.value || '',
                max_streams: homeRaw === '' ? '' : Number(homeRaw),
                max_home_streams: homeRaw === '' ? '' : Number(homeRaw),
                max_away_streams: awayRaw === '' ? '' : Number(awayRaw),
                max_devices: Number(document.getElementById('editMaxDevices')?.value || 5),
            };
            let data = await post(`/media-users/${uuid}/profile`, payload);
            if (data.success === false && data.can_merge && data.duplicate) {
                const label = data.duplicate.label || ('#' + data.duplicate.id);
                if (confirm(
                    (data.message || 'Ese email ya está en otra ficha.') +
                    '\n\n¿Fusionar esta ficha con «' + label + '»?\n' +
                    'Se conservan email, Telegram, la fecha más lejana y el mejor username.'
                )) {
                    data = await post(`/media-users/${uuid}/profile`, {
                        ...payload,
                        merge_if_duplicate: '1',
                    });
                } else {
                    throw new Error(data.message || 'Email ya usado en otra ficha');
                }
            }
            if (data.success === false) throw new Error(data.message || 'Error');
            toast(data.message || 'Datos guardados');
            if (data.redirect) {
                setTimeout(() => { location.href = data.redirect; }, 600);
            } else if (data.merged) {
                setTimeout(() => location.reload(), 600);
            }
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnMergeWith')?.addEventListener('click', async () => {
        const target = (document.getElementById('mergeWithTarget')?.value || '').trim();
        if (!target) {
            toast('Indica ID, email o username de la otra ficha');
            return;
        }
        if (!confirm(
            '¿Fusionar esta ficha con «' + target + '»?\n\n' +
            'Se archiva una y se conserva la más completa (días, email, Telegram, username Plex).'
        )) {
            return;
        }
        try {
            const data = await post(`/media-users/${uuid}/merge-with`, { target });
            if (data.success === false) throw new Error(data.message || 'No se pudo fusionar');
            toast(data.message || 'Fusionado');
            setTimeout(() => {
                location.href = data.redirect || '/media-users';
            }, 700);
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnDiscoverIdentity')?.addEventListener('click', async () => {
        try {
            const data = await post(`/media-users/${uuid}/discover-identity`, { apply: '1' });
            if (data.success === false) throw new Error(data.message || 'No encontrado');
            toast(data.message || 'Datos encontrados');
            setTimeout(() => location.reload(), 700);
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnActivate')?.addEventListener('click', async () => {
        try {
            const data = await post(`/media-users/${uuid}/activate`);
            toast(responseMessage(data, 'Usuario activado', 'No se pudo activar del todo'));
            location.reload();
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnSuspend')?.addEventListener('click', async () => {
        if (!confirm('¿Suspender este usuario? Se cortará el acceso a la biblioteca y se terminarán las sesiones activas.')) return;
        try {
            const data = await post(`/media-users/${uuid}/suspend`);
            toast(responseMessage(
                data,
                'Usuario suspendido. Acceso cortado.',
                'Marcado suspendido en el panel, pero NO se cortó el acceso en el servidor.'
            ));
            location.reload();
        } catch (err) {
            toast(err.message || 'Error al suspender');
        }
    });

    document.getElementById('btnRemoveServer')?.addEventListener('click', async () => {
        if (!confirm('¿Eliminar al usuario del servidor Plex/Jellyfin? Esta acción no se puede deshacer fácilmente.')) return;
        try {
            const data = await post(`/media-users/${uuid}/remove-server`);
            if (data.success === false) throw new Error(data.message || 'Error');
            toast(data.message);
            location.reload();
        } catch (err) {
            toast(err.message);
        }
    });

    async function forceMembershipSync(btn) {
        if (!btn) return;
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Comprobando…';
        const resultBox = document.getElementById('membershipResult');
        const resultLabel = document.getElementById('membershipResultLabel');
        const resultHint = document.getElementById('membershipResultHint');
        const badge = document.getElementById('membershipBadge');
        try {
            const data = await post(`/media-users/${uuid}/sync-membership`);
            const onServer = data.on_server;
            let label = 'Sin sync';
            let cls = 'bg-light text-dark border';
            let alertCls = 'alert-secondary';
            let hint = 'No se pudo determinar el estado.';
            if (data.success !== false && data.__httpOk !== false) {
                if (onServer === true) {
                    label = 'En biblioteca';
                    cls = 'bg-success';
                    alertCls = 'alert-success';
                    hint = 'Aparece en la lista de usuarios del servidor.';
                } else if (onServer === false) {
                    label = 'No está en el servidor';
                    cls = 'bg-danger';
                    alertCls = 'alert-danger';
                    hint = 'Tenía external_id en el panel pero ya no aparece en Plex/Jellyfin. Puedes eliminarlo del panel.';
                }
            }
            if (badge) {
                badge.className = 'badge ' + cls;
                badge.textContent = label;
            }
            if (resultBox) {
                const boxTone = onServer === true ? 'ok' : (onServer === false ? 'bad' : 'unknown');
                resultBox.className = 'mu-membership-box mu-membership-box--' + boxTone;
            }
            if (resultLabel) resultLabel.textContent = label;
            if (resultHint) resultHint.textContent = (typeof data.message === 'string' && data.message) ? data.message : hint;
            toast(responseMessage(
                data,
                onServer === true ? 'En biblioteca' : (onServer === false ? 'No está en el servidor' : 'Sincronización completada.'),
                'No se pudo sincronizar.'
            ));
            if (data.success !== false && data.__httpOk !== false) {
                setTimeout(() => location.reload(), 900);
            } else {
                btn.disabled = false;
                btn.innerHTML = original;
            }
        } catch (err) {
            toast(err.message || 'Error de red');
            btn.disabled = false;
            btn.innerHTML = original;
        }
    }

    document.getElementById('btnSyncMembership')?.addEventListener('click', function () {
        forceMembershipSync(this);
    });
    document.getElementById('btnSyncMembershipControl')?.addEventListener('click', function () {
        forceMembershipSync(this);
    });

    document.getElementById('stripePreset')?.addEventListener('change', (e) => {
        const opt = e.target.selectedOptions[0];
        if (!opt || opt.value === '') return;
        document.getElementById('stripeAmount').value = opt.dataset.price;
        document.getElementById('stripeDays').value = opt.dataset.days;
    });

    document.getElementById('btnStripeCheckout')?.addEventListener('click', async () => {
        const btn = document.getElementById('btnStripeCheckout');
        const amount = Number(document.getElementById('stripeAmount')?.value || 0);
        const days = Number(document.getElementById('stripeDays')?.value || 0);
        if (amount <= 0 || days <= 0) {
            toast('Introduce un importe y unos días válidos.');
            return;
        }

        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        try {
            const data = await post(`/media-users/${uuid}/stripe-checkout`, { amount, days, currency: 'EUR' });
            if (data.success === false || !data.__httpOk) {
                throw new Error(data.message || data.error || 'No se pudo generar el enlace de pago');
            }
            document.getElementById('stripeLink').value = data.checkout_url || '';
            document.getElementById('stripeLinkBox').classList.remove('d-none');
            toast(data.message || 'Enlace generado');
        } catch (err) {
            toast(err.message || 'Error al generar el pago con Stripe');
        } finally {
            btn.disabled = false;
            btn.innerHTML = original;
        }
    });

    document.getElementById('btnCopyStripeLink')?.addEventListener('click', () => {
        const input = document.getElementById('stripeLink');
        if (!input?.value) return;
        navigator.clipboard?.writeText(input.value).then(() => toast('Enlace copiado')).catch(() => {
            input.select();
            document.execCommand('copy');
            toast('Enlace copiado');
        });
    });

    document.getElementById('btnSendStripeLink')?.addEventListener('click', async () => {
        const link = document.getElementById('stripeLink')?.value || '';
        if (!link) {
            toast('Genera primero el enlace de pago.');
            return;
        }
        try {
            const data = await post(`/media-users/${uuid}/send-message`, {
                title: 'Pago pendiente',
                body: `Para renovar tu acceso, completa el pago aquí:\n${link}`,
            });
            if (data.success === false || !data.__httpOk) throw new Error(data.error || data.message || 'Error');
            toast(data.message || 'Enviado');
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnSendStripeWhatsapp')?.addEventListener('click', () => {
        const link = document.getElementById('stripeLink')?.value || '';
        if (!link) {
            toast('Genera primero el enlace de pago.');
            return;
        }
        window.open(waLink(`Hola! Para renovar tu acceso, completa el pago aquí:\n${link}`), '_blank');
    });

    document.getElementById('btnPortalLinkCreate')?.addEventListener('click', async () => {
        const btn = document.getElementById('btnPortalLinkCreate');
        btn.disabled = true;
        try {
            const data = await post(`/media-users/${uuid}/portal-link`, {
                purpose: document.getElementById('portalLinkPurpose')?.value || 'home',
                days: parseInt(document.getElementById('portalLinkDays')?.value || '30', 10),
            });
            if (data.success === false || !data.__httpOk) {
                throw new Error(data.message || data.error || 'No se pudo generar el enlace');
            }
            const box = document.getElementById('portalLinkBox');
            const input = document.getElementById('portalLinkUrl');
            if (input) input.value = data.url || '';
            box?.classList.remove('d-none');
            const status = document.getElementById('portalLinkStatus');
            if (status) {
                const until = (data.expires_at || '').toString().slice(0, 10);
                status.className = 'small mb-2 text-success';
                status.textContent = until
                    ? `Enlace activo hasta ${until}. Cópialo ahora.`
                    : 'Enlace activo. Cópialo ahora.';
            }
            toast(data.message || 'Enlace generado');
        } catch (err) {
            toast(err.message);
        } finally {
            btn.disabled = false;
        }
    });

    document.getElementById('btnPortalLinkRevoke')?.addEventListener('click', async () => {
        if (!confirm('¿Cancelar el enlace activo? El cliente ya no podrá entrar con él.')) return;
        try {
            const data = await post(`/media-users/${uuid}/portal-link/revoke`);
            if (data.success === false || !data.__httpOk) throw new Error(data.message || 'Error');
            document.getElementById('portalLinkBox')?.classList.add('d-none');
            const input = document.getElementById('portalLinkUrl');
            if (input) input.value = '';
            const status = document.getElementById('portalLinkStatus');
            if (status) {
                status.className = 'small mb-2 text-muted';
                status.textContent = 'No hay enlace activo.';
            }
            toast(data.message || 'Enlace cancelado');
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnCopyPortalLink')?.addEventListener('click', () => {
        const input = document.getElementById('portalLinkUrl');
        if (!input?.value) return;
        navigator.clipboard?.writeText(input.value).then(() => toast('Enlace copiado')).catch(() => {
            input.select();
            document.execCommand('copy');
            toast('Enlace copiado');
        });
    });

    document.getElementById('btnSendPortalTelegram')?.addEventListener('click', async () => {
        const url = document.getElementById('portalLinkUrl')?.value || '';
        if (!url) {
            toast('Genera primero el enlace.');
            return;
        }
        try {
            const data = await post(`/media-users/${uuid}/portal-link/send`, { url });
            if (data.success === false || !data.__httpOk) throw new Error(data.message || 'Error');
            toast(data.message || 'Enviado');
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnSendPortalWhatsapp')?.addEventListener('click', () => {
        const url = document.getElementById('portalLinkUrl')?.value || '';
        if (!url) {
            toast('Genera primero el enlace.');
            return;
        }
        window.open(waLink(`Hola! Entra a tu cuenta (sin contraseña):\n${url}`), '_blank');
    });

    document.getElementById('btnSendMsg')?.addEventListener('click', async () => {
        try {
            const data = await post(`/media-users/${uuid}/send-message`, {
                title: document.getElementById('msgTitle')?.value || 'Aviso',
                body: document.getElementById('msgBody')?.value || '',
            });
            if (data.success === false || !data.__httpOk) throw new Error(data.error || data.message || 'Error');
            toast(data.message || 'Enviado');
            location.reload();
        } catch (err) {
            toast(err.message);
        }
    });

    document.getElementById('btnSendMsgWhatsapp')?.addEventListener('click', () => {
        const body = document.getElementById('msgBody')?.value || '';
        if (!body.trim()) {
            toast('Escribe el mensaje.');
            return;
        }
        window.open(waLink(body), '_blank');
    });

    function copyText(value, okMsg) {
        const text = (value || '').toString();
        if (!text) {
            toast('No hay nada que copiar.');
            return;
        }
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(text).then(() => toast(okMsg)).catch(() => {
                const ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
                toast(okMsg);
            });
            return;
        }
        toast(okMsg);
    }

    function applyJellyfinCredentials(username, password, text) {
        const userInput = document.getElementById('jellyfinUsername');
        const passInput = document.getElementById('jellyfinPassword');
        const textArea = document.getElementById('jellyfinCredentialsText');
        if (userInput && username) userInput.value = username;
        if (passInput) {
            passInput.value = password || '';
        }
        if (textArea && typeof text === 'string') textArea.value = text;
        const hasPass = !!(password && String(password).length);
        ['btnCopyJellyfinPassword', 'btnCopyJellyfinCredentials'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.disabled = !hasPass;
        });
    }

    async function pushJellyfinPassword(customPassword) {
        const payload = customPassword ? { password: customPassword } : {};
        const data = await post(`/media-users/${uuid}/jellyfin-password/regenerate`, payload);
        if (data.success === false || !data.__httpOk) {
            throw new Error(data.message || data.error || 'Error');
        }
        applyJellyfinCredentials(data.username, data.password, data.credentials_text || '');
        return data;
    }

    document.getElementById('btnSaveAccess')?.addEventListener('click', async () => {
        const plex = !!document.getElementById('accessPlex')?.checked;
        const jellyfin = !!document.getElementById('accessJellyfin')?.checked;
        if (!plex && !jellyfin) {
            toast('Elige al menos Plex o Jellyfin');
            return;
        }
        const btn = document.getElementById('btnSaveAccess');
        const statusEl = document.getElementById('accessStatus');
        const original = btn?.innerHTML;
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando…';
        }
        try {
            const data = await post(`/media-users/${uuid}/access`, { plex, jellyfin });
            if (data.success === false || !data.__httpOk) {
                throw new Error(data.message || data.error || 'Error');
            }
            if (statusEl) {
                statusEl.classList.remove('d-none', 'alert-danger');
                statusEl.classList.add('alert-success');
                statusEl.textContent = data.message || 'Acceso actualizado';
            }
            if (data.state?.label) {
                const label = document.getElementById('accessLabel');
                if (label) label.textContent = data.state.label;
            }
            if (data.password) {
                applyJellyfinCredentials(data.username, data.password, data.credentials_text || '');
            }
            toast(data.message || 'Acceso actualizado');
            setTimeout(() => location.reload(), 700);
        } catch (err) {
            if (statusEl) {
                statusEl.classList.remove('d-none', 'alert-success');
                statusEl.classList.add('alert-danger');
                statusEl.textContent = err.message || 'No se pudo guardar';
            }
            toast(err.message || 'No se pudo guardar el acceso');
        } finally {
            if (btn && original) {
                btn.disabled = false;
                btn.innerHTML = original;
            }
        }
    });

    document.getElementById('btnRevealJellyfinPassword')?.addEventListener('click', () => {
        const input = document.getElementById('jellyfinPassword');
        if (!input) return;
        // Campo editable: alternar type por si en algún momento está en password.
        input.type = input.type === 'password' ? 'text' : (input.type === 'text' ? 'password' : 'text');
    });

    document.getElementById('btnCopyJellyfinUser')?.addEventListener('click', () => {
        copyText(document.getElementById('jellyfinUsername')?.value || '', 'Usuario copiado');
    });

    document.getElementById('btnCopyJellyfinPassword')?.addEventListener('click', () => {
        copyText(document.getElementById('jellyfinPassword')?.value || '', 'Contraseña copiada');
    });

    document.getElementById('btnCopyJellyfinCredentials')?.addEventListener('click', () => {
        copyText(document.getElementById('jellyfinCredentialsText')?.value || '', 'Mensaje copiado');
    });

    document.getElementById('btnSetJellyfinPassword')?.addEventListener('click', async () => {
        const password = (document.getElementById('jellyfinPassword')?.value || '').trim();
        if (password.length < 4) {
            toast('Escribe una contraseña de al menos 4 caracteres');
            return;
        }
        if (!confirm('¿Aplicar esta contraseña en Jellyfin?')) return;
        const btn = document.getElementById('btnSetJellyfinPassword');
        const original = btn?.innerHTML;
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Aplicando…';
        }
        try {
            const data = await pushJellyfinPassword(password);
            toast(data.message || 'Contraseña aplicada');
        } catch (err) {
            toast(err.message || 'No se pudo aplicar');
        } finally {
            if (btn && original) {
                btn.disabled = false;
                btn.innerHTML = original;
            }
        }
    });

    document.getElementById('btnRegenJellyfinPassword')?.addEventListener('click', async () => {
        if (!confirm('¿Regenerar la contraseña en Jellyfin? La anterior dejará de funcionar.')) return;
        const btn = document.getElementById('btnRegenJellyfinPassword');
        const original = btn?.innerHTML;
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Regenerando…';
        }
        try {
            const data = await pushJellyfinPassword(null);
            toast(data.message || 'Contraseña regenerada');
        } catch (err) {
            toast(err.message || 'No se pudo regenerar');
        } finally {
            if (btn && original) {
                btn.disabled = false;
                btn.innerHTML = original;
            }
        }
    });

    document.getElementById('btnSendJellyfinTelegram')?.addEventListener('click', async () => {
        try {
            const data = await post(`/media-users/${uuid}/jellyfin-credentials/send`);
            if (data.success === false || !data.__httpOk) {
                throw new Error(data.message || data.error || 'Error');
            }
            if (data.credentials_text) {
                applyJellyfinCredentials(data.username, data.password, data.credentials_text);
            }
            toast(data.message || 'Credenciales enviadas por Telegram');
        } catch (err) {
            toast(err.message || 'No se pudo enviar');
        }
    });

    document.getElementById('btnSendJellyfinWhatsapp')?.addEventListener('click', () => {
        const text = document.getElementById('jellyfinCredentialsText')?.value || '';
        if (!text.trim()) {
            toast('No hay credenciales para enviar. Regenera la contraseña primero.');
            return;
        }
        window.open(waLink(text), '_blank');
    });

    document.addEventListener('click', async function (e) {
        const retryBtn = e.target.closest('.btn-retry-msg');
        if (retryBtn) {
            const msgId = Number(retryBtn.dataset.msgId || 0);
            if (!msgId || !uuid) return;
            if (!confirm('¿Reintentar el envío de este aviso por Telegram?')) return;
            retryBtn.disabled = true;
            try {
                const data = await post(`/media-users/${uuid}/messages/${msgId}/retry`);
                if (data.success === false || !data.__httpOk) {
                    throw new Error(data.message || data.error || 'No se pudo reenviar');
                }
                toast(data.message || 'Aviso reenviado');
                location.reload();
            } catch (err) {
                toast(err.message || 'Error al reintentar');
                retryBtn.disabled = false;
            }
            return;
        }

        const btn = e.target.closest('.btn-kill-session');
        if (!btn) return;
        if (!confirm('¿Detener esta reproducción?')) return;
        btn.disabled = true;
        try {
            const data = await post('/activity/kill', {
                server_id: Number(btn.dataset.serverId),
                session_id: btn.dataset.sessionId,
            });
            if (data.success === false || !data.__httpOk) throw new Error(data.error || data.message || 'Error');
            toast(data.message || 'Reproducción detenida');
            btn.closest('.session-card')?.closest('.session-col')?.remove();
        } catch (err) {
            toast(err.message);
            btn.disabled = false;
        }
    });

    document.querySelectorAll('.btn-ep-kind').forEach((btn) => {
        btn.addEventListener('click', async () => {
            try {
                const data = await post(`/media-users/${uuid}/endpoints/${btn.dataset.epId}/kind`, {
                    kind: btn.dataset.kind,
                });
                if (data.success === false || !data.__httpOk) throw new Error(data.message || 'Error');
                location.reload();
            } catch (err) {
                toast(err.message);
            }
        });
    });

    const playbackMoreBtn = document.getElementById('playback-history-more');
    const playbackBody = document.getElementById('playback-history-body');

    function formatPlaybackDuration(seconds, endedAt) {
        const sec = Number(seconds || 0);
        if (sec > 0) {
            const h = Math.floor(sec / 3600);
            const m = Math.floor((sec % 3600) / 60);
            if (h > 0) return `${h}h ${String(m).padStart(2, '0')}m`;
            return m > 0 ? `${m} min` : `${sec} s`;
        }
        if (!endedAt) return 'En curso';
        return '—';
    }

    function playbackRowHtml(row) {
        const title = String(row.title || '—');
        const subtitle = String(row.subtitle || '').trim();
        const server = String(row.server_name || '').trim();
        const player = String(row.player || '—');
        const device = String(row.device || '').trim();
        const ip = String(row.ip_address || '').trim();
        const started = String(row.started_at || '—');
        const duration = formatPlaybackDuration(row.duration_seconds, row.ended_at);
        return `<tr>
            <td class="small">
                <div class="fw-semibold">${escapeHtml(title)}</div>
                ${subtitle ? `<div class="text-muted">${escapeHtml(subtitle)}</div>` : ''}
                ${server ? `<div class="text-muted">${escapeHtml(server)}</div>` : ''}
            </td>
            <td class="small">
                ${escapeHtml(player)}
                ${device ? `<div class="text-muted">${escapeHtml(device)}</div>` : ''}
                ${ip ? `<div class="text-muted"><code>${escapeHtml(ip)}</code></div>` : ''}
            </td>
            <td class="small text-nowrap">${escapeHtml(started)}</td>
            <td class="small text-nowrap">${escapeHtml(duration)}</td>
        </tr>`;
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[ch]));
    }

    if (playbackMoreBtn && playbackBody) {
        playbackMoreBtn.addEventListener('click', async () => {
            const page = Number(playbackMoreBtn.dataset.page || 1) + 1;
            const limit = Number(playbackMoreBtn.dataset.limit || 40);
            playbackMoreBtn.disabled = true;
            try {
                const res = await fetch(`/media-users/${encodeURIComponent(uuid)}/playback-history?page=${page}&limit=${limit}`, {
                    headers: { Accept: 'application/json' },
                });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Error');
                const items = Array.isArray(data.items) ? data.items : [];
                if (items.length === 0) {
                    playbackMoreBtn.remove();
                    return;
                }
                playbackBody.insertAdjacentHTML('beforeend', items.map(playbackRowHtml).join(''));
                playbackMoreBtn.dataset.page = String(page);
                const loaded = playbackBody.querySelectorAll('tr').length;
                if (loaded >= Number(data.total || 0)) {
                    playbackMoreBtn.remove();
                }
            } catch (err) {
                toast(err.message || 'No se pudo cargar más');
            } finally {
                playbackMoreBtn.disabled = false;
            }
        });
    }

    const tabStorageKey = `media-user-tab:${uuid}`;
    const tabEl = document.getElementById('mediaUserTabs');

    function showMediaUserTab(tabId, scrollToId) {
        const btn = document.querySelector(`[data-bs-target="#${tabId}"]`);
        if (btn && window.bootstrap?.Tab) {
            window.bootstrap.Tab.getOrCreateInstance(btn).show();
        }
        if (scrollToId) {
            requestAnimationFrame(() => {
                document.getElementById(scrollToId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }
    }

    document.querySelectorAll('[data-mu-tab]').forEach((el) => {
        el.addEventListener('click', () => {
            showMediaUserTab(el.dataset.muTab, el.dataset.muSubtab || '');
        });
    });

    document.querySelectorAll('[data-mu-scroll]').forEach((el) => {
        el.addEventListener('click', () => {
            const target = document.getElementById(el.dataset.muScroll);
            target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    tabEl?.addEventListener('shown.bs.tab', (e) => {
        const target = e.target?.getAttribute('data-bs-target');
        if (target) {
            try {
                sessionStorage.setItem(tabStorageKey, target.slice(1));
            } catch (_) { /* ignore */ }
        }
    });

    const hashTabMap = {
        'portal-link': ['tab-comunicacion', 'portal-link'],
        stripe: ['tab-comunicacion', 'stripe'],
    };
    const hash = (location.hash || '').replace(/^#/, '');
    if (hashTabMap[hash]) {
        const [tabId, scrollId] = hashTabMap[hash];
        showMediaUserTab(tabId, scrollId);
    } else {
        try {
            const saved = sessionStorage.getItem(tabStorageKey);
            if (saved) {
                showMediaUserTab(saved);
            }
        } catch (_) { /* ignore */ }
    }
})();
