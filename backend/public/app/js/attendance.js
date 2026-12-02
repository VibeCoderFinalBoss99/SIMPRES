/* Check-in/check-out, peta, hasil absensi, tugas lapangan (AttendanceScreens.kt dan OsmMap.kt). */
'use strict';

const AttendanceFlow = { kind: 'check-in', attendance: null, message: null, workInfo: null, distanceM: null, accuracyM: null, location: null, fieldDuty: false };

// ------------------------------------------------------------------ peta OpenStreetMap (OsmMap.kt)
const OsmMap = {
    TILE: 256,
    cache: new Map(),

    tile(z, x, y) {
        const key = `${z}/${x}/${y}`;
        if (!this.cache.has(key)) {
            this.cache.set(key, new Promise(resolve => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = () => { this.cache.delete(key); resolve(null); };
                img.src = `https://tile.openstreetmap.org/${key}.png`;
            }));
        }
        return this.cache.get(key);
    },

    pixel(lat, lng, zoom) {
        const size = this.TILE * 2 ** zoom;
        const r = lat * Math.PI / 180;
        return [(lng + 180) / 360 * size, (1 - Math.log(Math.tan(r) + 1 / Math.cos(r)) / Math.PI) / 2 * size];
    },

    /** Menggambar peta di kanvas: tile, lingkaran radius, titik Puskesmas, posisi pegawai. */
    async draw(canvas, w, h, place, me, color, zoomDelta, panX, panY) {
        const metersPerPx0 = 156543.03392 * Math.cos(place.latitude * Math.PI / 180);
        let span = place.radius_m * 2.6;
        if (me) span = Math.max(span, distanceM(place.latitude, place.longitude, me.latitude, me.longitude) * 1.3 + place.radius_m);
        const zoom = Math.min(19, Math.max(3, Math.floor(Math.log2(metersPerPx0 * Math.min(w, h) / span)) + zoomDelta));
        const p = this.pixel(place.latitude, place.longitude, zoom);
        const m = me ? this.pixel(me.latitude, me.longitude, zoom) : null;
        const cx = (m ? (p[0] + m[0]) / 2 : p[0]) + panX;
        const cy = (m ? (p[1] + m[1]) / 2 : p[1]) + panY;
        const left = cx - w / 2, top = cy - h / 2;
        const keys = [];
        for (let tx = Math.floor(left / this.TILE); tx <= Math.floor((left + w) / this.TILE); tx++)
            for (let ty = Math.floor(top / this.TILE); ty <= Math.floor((top + h) / this.TILE); ty++) keys.push([tx, ty]);
        const tiles = await Promise.all(keys.map(([x, y]) => this.tile(zoom, x, y)));
        if (tiles.every(t => !t)) return false;

        const dpr = window.devicePixelRatio || 1;
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        const g = canvas.getContext('2d');
        g.setTransform(dpr, 0, 0, dpr, 0, 0);
        g.fillStyle = '#F2EFE9';
        g.fillRect(0, 0, w, h);
        keys.forEach(([x, y], i) => { if (tiles[i]) g.drawImage(tiles[i], x * this.TILE - left, y * this.TILE - top, this.TILE, this.TILE); });

        const px = p[0] - left, py = p[1] - top;
        const radiusPx = place.radius_m / (metersPerPx0 / 2 ** zoom);
        g.beginPath(); g.arc(px, py, radiusPx, 0, Math.PI * 2);
        g.globalAlpha = 40 / 255; g.fillStyle = color; g.fill();
        g.globalAlpha = 1; g.setLineDash([8, 6]); g.lineWidth = 2.5; g.strokeStyle = color; g.stroke(); g.setLineDash([]);
        this.dot(g, px, py, color);
        if (m) this.dot(g, m[0] - left, m[1] - top, '#1A73E8');
        return true;
    },

    dot(g, x, y, color) {
        g.beginPath(); g.arc(x, y, 9, 0, Math.PI * 2); g.fillStyle = '#FFFFFF'; g.fill();
        g.beginPath(); g.arc(x, y, 6.5, 0, Math.PI * 2); g.fillStyle = color; g.fill();
    },
};

/** Jarak dua titik (meter), rumus haversine seperti Location.distanceBetween. */
function distanceM(lat1, lng1, lat2, lng2) {
    const R = 6371008.8, toRad = d => d * Math.PI / 180;
    const a = Math.sin(toRad(lat2 - lat1) / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(toRad(lng2 - lng1) / 2) ** 2;
    return 2 * R * Math.asin(Math.sqrt(a));
}

/** Peta yang bisa digeser, dicubit, diketuk dua kali, dan diperbesar dengan tombol + dan -. */
function showMap(view, ctx, me) {
    const place = Session.user?.work_location;
    if (!place) return;
    const box = find(view, 'mapBox');
    const image = find(view, 'mapImage');
    box.style.overflow = 'hidden';
    box.style.touchAction = 'none';
    let canvas = image.querySelector('canvas');
    if (!canvas) { image.innerHTML = '<canvas style="width:100%;height:100%;display:block"></canvas>'; canvas = image.firstChild; }
    const color = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim() || '#1B3F8F';
    const state = ctx.mapState || (ctx.mapState = { zoom: 0, panX: 0, panY: 0 });
    ctx.mapMe = me;

    const render = async () => {
        const w = box.clientWidth, h = box.clientHeight;
        if (!w || !ctx.alive) return;
        const ok = await OsmMap.draw(canvas, w, h, place, ctx.mapMe, color, state.zoom, state.panX, state.panY);
        if (!ok || !ctx.alive) return;
        canvas.style.transform = '';
        show(image, true);
        box.querySelectorAll('[data-tag=fence],[data-tag=drop]').forEach(v => show(v, false));
        show(find(view, 'tvMapCredit'), true);
        show(find(view, 'mapZoom'), true);
    };
    ctx.renderMap = render;
    const zoom = step => {
        const next = Math.min(5, Math.max(-8, state.zoom + step));
        const f = 2 ** (next - state.zoom);
        state.panX *= f; state.panY *= f; state.zoom = next;
        render();
    };
    if (!ctx.mapBound) {
        ctx.mapBound = true;
        onClick(view, 'btnZoomIn', () => zoom(1));
        onClick(view, 'btnZoomOut', () => zoom(-1));
        const pts = new Map();
        let down = null, dragging = false, pinchStart = 0, pinch = 1, lastTap = 0;
        box.addEventListener('pointerdown', e => {
            if (e.target.closest('#mapZoom')) return;
            pts.set(e.pointerId, [e.clientX, e.clientY]);
            box.setPointerCapture(e.pointerId);
            if (pts.size === 1) {
                down = [e.clientX, e.clientY]; dragging = false;
                const now = Date.now();
                if (now - lastTap < 300) zoom(1);
                lastTap = now;
            } else if (pts.size === 2) {
                const [a, b] = [...pts.values()];
                pinchStart = Math.hypot(a[0] - b[0], a[1] - b[1]); pinch = 1;
                canvas.style.transform = '';
            }
        });
        box.addEventListener('pointermove', e => {
            if (!pts.has(e.pointerId)) return;
            pts.set(e.pointerId, [e.clientX, e.clientY]);
            if (pts.size === 2) {
                const [a, b] = [...pts.values()];
                pinch = Math.min(4, Math.max(0.25, Math.hypot(a[0] - b[0], a[1] - b[1]) / pinchStart));
                canvas.style.transform = `scale(${pinch})`;
            } else if (pts.size === 1 && down) {
                const dx = e.clientX - down[0], dy = e.clientY - down[1];
                if (!dragging && Math.hypot(dx, dy) > 8) dragging = true;
                if (dragging) canvas.style.transform = `translate(${dx}px,${dy}px)`;
            }
        });
        const up = e => {
            if (!pts.has(e.pointerId)) return;
            const wasPinch = pts.size === 2;
            pts.delete(e.pointerId);
            if (wasPinch) {
                const step = Math.round(Math.log2(pinch));
                if (step) zoom(step); else canvas.style.transform = '';
                down = null;
            } else if (pts.size === 0 && dragging && down) {
                state.panX -= e.clientX - down[0];
                state.panY -= e.clientY - down[1];
                dragging = false; down = null;
                render();
            }
        };
        box.addEventListener('pointerup', up);
        box.addEventListener('pointercancel', up);
    }
    requestAnimationFrame(render);
}

// ------------------------------------------------------------------ GPS (Locator.kt)
const Locator = {
    current() {
        return new Promise(resolve => {
            if (!navigator.geolocation) return resolve({ error: 'unsupported' });
            navigator.geolocation.getCurrentPosition(
                p => resolve({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: p.coords.accuracy }),
                e => resolve({ error: e.code === 1 ? 'denied' : 'failed' }),
                { enableHighAccuracy: true, timeout: 25000, maximumAge: 0 });
        });
    },
    body(loc, uuid) {
        return {
            latitude: loc.latitude, longitude: loc.longitude, accuracy: loc.accuracy,
            // Browser tidak bisa mendeteksi lokasi palsu atau emulator; server tetap memeriksa radius dan akurasi.
            is_mock: false, is_emulator: false, client_uuid: uuid,
            device_info: ('Web · ' + deviceName() + ' · ' + navigator.userAgent).slice(0, 255),
        };
    },
};

// ------------------------------------------------------------------ Check-in / check-out
defineScreen('checkIn', {
    layout: 'fragment_checkin',
    onReady(view, args, ctx) {
        ctx.kind = args.kind || 'check-in';
        setText(find(view, 'tvScreenTitle'), S(ctx.kind === 'check-out' ? 'checkout_title' : 'checkin_title'));
        const loc = Session.user?.work_location;
        if (loc) {
            setText(find(view, 'tvAreaSub'), S('checkin_area_sub', loc.name, loc.radius_m));
            setText(find(view, 'tvOfficeName'), loc.name);
            setText(find(view, 'tvOfficeAddress'), [loc.address?.trim() || null, `Radius ${loc.radius_m} m`].filter(Boolean).join(' · '));
        }
        setText(find(view, 'tvServerTime'), Format.nowTime());
        ['tvDistance', 'tvAccuracy', 'tvSchedule'].forEach(id => setText(find(view, id), '-'));
        // Check-out tugas lapangan: foto wajib. Tanpa foto, tombol Coba lagi membuka kamera lagi.
        const duty = ctx.kind === 'check-out' && AttendanceFlow.fieldDuty;
        ctx.begin = () => takeSelfie(duty).then(photo => {
            if (!ctx.alive) return;
            if (duty && !photo) { ctx.needPhoto = true; showStatus(view, S('duty_photo_required'), true); return alertDialog(S('duty_photo_required')); }
            ctx.needPhoto = false;
            ctx.photo = photo;
            locateAndSend(view, ctx);
        });
        const retry = () => (ctx.needPhoto ? ctx.begin() : locateAndSend(view, ctx));
        onClick(view, 'btnLocate', retry);
        onClick(view, 'btnAuto', retry);
        showMap(view, ctx, null);
        // Selfie bukti kehadiran dulu (tidak wajib), lalu lokasi dikirim.
        ctx.begin();
    },
});

/**
 * Selfie saat absen (bukan pengenalan wajah). Kamera hanya bisa dibuka dari ketukan pengguna (aturan Safari iPhone),
 * jadi selalu lewat tombol di dialog. Hasil: Blob JPEG kecil tanpa EXIF, atau null (absen tanpa foto).
 */
function takeSelfie(mandatory = false) {
    const user = Session.user;
    if (!user) return Promise.resolve(null);
    const declinedKey = 'selfie_declined_' + user.id;
    if (!mandatory && !user.photo_consent && store.get(declinedKey)) return Promise.resolve(null);
    return new Promise(resolve => {
        const input = el('<input type="file" accept="image/*" capture="user" hidden>');
        document.body.appendChild(input);
        let finished = false;
        let picked = false;
        const done = blob => {
            if (finished) return;
            finished = true;
            input.remove();
            window.removeEventListener('focus', onReturn);
            document.removeEventListener('visibilitychange', onReturn);
            if (!blob && !mandatory) toast(S('selfie_skipped'));
            resolve(blob);
        };
        input.addEventListener('change', async () => {
            picked = true;
            done(input.files[0] ? await compressSelfie(input.files[0]) : null);
        });
        input.addEventListener('cancel', () => done(null));
        // Safari lama tidak punya event "cancel": jika pengguna kembali dari kamera tanpa foto, absen tetap lanjut.
        const onReturn = () => {
            if (document.visibilityState === 'hidden') return;
            setTimeout(() => { if (!picked) done(null); }, 3000);
        };
        const open = () => {
            input.click();
            setTimeout(() => {
                window.addEventListener('focus', onReturn);
                document.addEventListener('visibilitychange', onReturn);
            }, 500);
        };
        if (mandatory) {
            dialog({ title: S('duty_photo_title'), message: S('duty_photo_body'), cancelable: false,
                buttons: [{ text: S('web_selfie_take'), onClick: open }] });
        } else if (user.photo_consent) {
            dialog({
                title: S('selfie_consent_title'), message: S('web_selfie_body'), cancelable: false,
                buttons: [{ text: S('selfie_decline'), onClick: () => done(null) }, { text: S('web_selfie_take'), onClick: open }],
            });
        } else {
            dialog({
                title: S('selfie_consent_title'), message: S('selfie_consent_body'), cancelable: false,
                buttons: [
                    { text: S('selfie_decline'), onClick: () => { store.set(declinedKey, true); done(null); } },
                    {
                        text: S('selfie_agree'), onClick: () => {
                            open(); // dibuka langsung di dalam ketukan, baru persetujuan dikirim ke server
                            api.photoConsent({ agree: true }).then(r => { if (r.ok) Session.user = r.value.user; });
                        },
                    },
                ],
            });
        }
    });
}

/** Foto dikecilkan maksimal 720 px lewat canvas, sehingga metadata EXIF (termasuk lokasi GPS) ikut terbuang. */
async function compressSelfie(file) {
    try {
        const url = URL.createObjectURL(file);
        const img = await new Promise((ok, fail) => { const i = new Image(); i.onload = () => ok(i); i.onerror = fail; i.src = url; });
        URL.revokeObjectURL(url);
        const scale = Math.min(1, 720 / Math.max(img.naturalWidth, img.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(img.naturalWidth * scale);
        canvas.height = Math.round(img.naturalHeight * scale);
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        return await new Promise(ok => canvas.toBlob(ok, 'image/jpeg', 0.8));
    } catch {
        return null;
    }
}

function showStatus(view, text, retry) {
    setText(find(view, 'tvHint'), text);
    const btn = find(view, 'btnAuto');
    setText(btn, retry ? S('checkin_retry') : text);
    setEnabled(btn, retry);
}

async function locateAndSend(view, ctx) {
    if (ctx.busy) return;
    ctx.busy = true;
    showStatus(view, S('checkin_locating'), false);
    const location = await Locator.current();
    if (!ctx.alive) return;
    if (location.error) {
        ctx.busy = false;
        return showStatus(view, S(location.error === 'denied' ? 'msg_need_location' : 'msg_gps_failed'), true);
    }
    showLocalPreview(view, ctx, location);
    showStatus(view, S('checkin_sending'), false);
    const uuid = Outbox.newUuid();
    const body = Locator.body(location, uuid);
    AttendanceFlow.kind = ctx.kind;
    AttendanceFlow.accuracyM = location.accuracy;
    let payload = body;
    if (ctx.photo) {
        // Dengan selfie: dikirim sebagai form (boolean ditulis 1/0 supaya lolos validasi server).
        payload = new FormData();
        Object.entries(body).forEach(([k, v]) => { if (v !== null && v !== undefined) payload.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v); });
        payload.append('photo', ctx.photo, 'selfie.jpg');
    }
    const r = ctx.kind === 'check-out' ? await api.checkOut(payload) : await api.checkIn(payload);
    ctx.busy = false;
    if (!ctx.alive) return;
    if (r.ok) {
        AttendanceFlow.attendance = r.value.data;
        AttendanceFlow.message = r.value.message;
        AttendanceFlow.workInfo = r.value.work_info || null;
        replace(ctx.kind === 'check-out' ? 'checkOutSuccess' : 'checkInSuccess');
    } else if (r.offline) {
        Outbox.add({ kind: ctx.kind, body: { ...body, source: 'offline' }, savedAt: new Date().toTimeString().slice(0, 8) });
        replace('offlineSaved');
    } else {
        AttendanceFlow.message = r.message;
        AttendanceFlow.distanceM = r.body?.distance_m ?? null;
        if (r.code === 422 && r.message.includes('luar radius')) replace('outsideRadius');
        else { showStatus(view, r.message, true); alertDialog(r.message, S('checkin_failed_title')); }
    }
}

function showLocalPreview(view, ctx, location) {
    AttendanceFlow.location = location;
    showMap(view, ctx, location);
    const loc = Session.user?.work_location;
    if (!loc) return;
    const d = distanceM(location.latitude, location.longitude, loc.latitude, loc.longitude);
    const inside = d <= loc.radius_m;
    setText(find(view, 'tvDistance'), Format.meters(d));
    setText(find(view, 'tvMyCoords'), S('place_coords', location.latitude, location.longitude, location.accuracy));
    const chip = find(view, 'tvOfficeDistance');
    setText(chip, d >= 1000 ? `${(d / 1000).toFixed(1).replace('.', ',')} km` : Format.meters(d));
    setBg(chip, inside ? 'bg_chip_success' : 'bg_chip_danger');
    setColor(chip, inside ? 'success' : 'danger');
    showAddress(view, ctx, location);
    setText(find(view, 'tvAccuracy'), S('checkin_accuracy', Math.round(location.accuracy)));
    setText(find(view, 'tvAreaTitle'), S(inside ? 'checkin_inside' : 'checkin_outside'));
    // Ikon ikut status: centang hijau di dalam area, tanda peringatan merah di luar area.
    setBg(find(view, 'tileArea'), inside ? 'bg_tile_success' : 'bg_tile_danger');
    const ic = find(view, 'ivArea');
    setImage(ic, inside ? 'ic_check_circle' : 'ic_warning');
    setTint(ic, inside ? 'success' : 'danger');
}

/** Nama tempat dari titik GPS (pengganti Geocoder Android). Jika gagal, cukup "Koordinat GPS". */
async function showAddress(view, ctx, location) {
    let address = null;
    try {
        const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=18&accept-language=id&lat=${location.latitude}&lon=${location.longitude}`;
        const a = (await (await fetch(url)).json()).address || {};
        const place = a.road || a.pedestrian || a.amenity || a.building;
        address = [...new Set([place, a.village || a.suburb || a.neighbourhood, a.city || a.town || a.county].filter(Boolean))].join(', ') || null;
    } catch { /* tidak ada internet */ }
    if (ctx.alive) setText(find(view, 'tvMyPlace'), address || S('place_gps_only'));
}

defineScreen('outsideRadius', {
    layout: 'fragment_outside_radius',
    onReady(view, args, ctx) {
        showMap(view, ctx, AttendanceFlow.location);
        const distance = Format.meters(AttendanceFlow.distanceM);
        setText(find(view, 'tvHeadline'), S('outside_headline', distance));
        setText(find(view, 'tvDistance'), distance);
        setText(find(view, 'tvAccuracy'), Format.meters(AttendanceFlow.accuracyM));
        const place = Session.user?.work_location;
        setText(find(view, 'tvRadius'), `${place?.radius_m ?? 100} m`);
        setText(find(view, 'tvMessage'), AttendanceFlow.message || S('outside_radius_absen_hanya_bisa_dalam', place?.radius_m ?? 100, place?.name ?? 'Puskesmas'));
        const again = () => replace('checkIn', { kind: AttendanceFlow.kind });
        onClick(view, 'btnRefresh', again);
        onClick(view, 'btnLocate', again);
        // Tugas Lapangan bisa diajukan semua pegawai (shift maupun non-shift).
        onClick(view, 'rowFieldDuty', () => go('fieldDuty'));
        later(ctx, 300, () => CoachMarks.showOnce('outside', [
            { target: find(view, 'rowFieldDuty'), title: 'guide_outside_title', body: 'guide_outside_body' },
            { target: find(view, 'btnRefresh'), title: 'guide_retry_title', body: 'guide_retry_body' },
        ]));
    },
});

function fillResult(view, checkOut) {
    const a = AttendanceFlow.attendance;
    if (!a) return;
    const place = Session.user?.work_location?.name || 'Puskesmas';
    setText(find(view, 'tvTime'), Format.time(checkOut ? a.check_out_at : a.check_in_at));
    setText(find(view, 'tvPlace'), S('result_place', place, Format.meters(checkOut ? a.check_out_distance_m : a.check_in_distance_m)));
    const [note, warn] = checkOut && a.early_leave_minutes > 0 ? [`Pulang cepat ${a.early_leave_minutes} menit`, true]
        : checkOut ? ['Sesuai jadwal', false]
            : a.status === 'terlambat' ? [S('result_late', a.late_minutes), true] : ['Tepat waktu', false];
    const tv = find(view, 'tvNote');
    setText(tv, note);
    setColor(tv, warn ? 'warn' : 'success');
    if (AttendanceFlow.message) setText(find(view, 'tvSubtitle'), AttendanceFlow.message);
    // Jam kerja hari ini (check-in: sesuai jadwal; check-out: lama bekerja).
    const info = AttendanceFlow.workInfo || (checkOut && a.work_minutes != null ? `Hari ini Anda bekerja ${Format.duration(a.work_minutes)}.` : null);
    show(find(view, 'cardWorkInfo'), !!info);
    setText(find(view, 'tvWorkInfo'), info || '');
}

['checkInSuccess', 'checkOutSuccess'].forEach(name => defineScreen(name, {
    layout: name === 'checkInSuccess' ? 'fragment_checkin_success' : 'fragment_checkout_success',
    onReady(view) {
        fillResult(view, name === 'checkOutSuccess');
        onClick(view, 'btnPrimary', () => backTo('home'));
        onClick(view, 'tvDetail', () => go('history'));
    },
}));

defineScreen('offlineSaved', {
    layout: 'fragment_offline_saved',
    onReady(view) {
        setText(find(view, 'tvType'), S(AttendanceFlow.kind === 'check-out' ? 'checkout_title' : 'checkin_title'));
        setText(find(view, 'tvTime'), Format.nowTime());
        setText(find(view, 'tvQueue'), S('queue_count', Outbox.all().length));
        onClick(view, 'btnRetry', async () => {
            const sent = await Outbox.flush();
            if (!Outbox.all().length) { toast(S('msg_sync_done', sent)); backTo('home'); } else toast(S('msg_still_offline'));
        });
        onClick(view, 'btnPrimary', () => backTo('home'));
    },
});

// Antrean terkirim otomatis begitu internet tersambung lagi (pengganti WorkManager).
window.addEventListener('online', () => { if (Session.isLoggedIn && Outbox.all().length) Outbox.flush(); });

// ------------------------------------------------------------------ Tugas lapangan
defineScreen('fieldDuty', {
    layout: 'fragment_field_duty',
    onReady(view, args, ctx) {
        later(ctx, 300, () => CoachMarks.showOnce('field_duty', [
            { target: find(view, 'tvDutyType'), title: 'guide_duty_place_title', body: 'guide_duty_place_body' },
            { target: find(view, 'boxPhoto'), title: 'guide_duty_photo_title', body: 'guide_duty_photo_body' },
            { target: find(view, 'btnSubmit'), title: 'guide_duty_send_title', body: 'guide_duty_send_body' },
        ]));
        const place = find(view, 'tvDutyType');
        const letter = find(view, 'etLetterNo');
        const reason = find(view, 'etReason');
        reason.value = '';
        ctx.photo = null;
        ctx.gps = null;
        onClickEl(place, () => {
            const input = el('<textarea rows="1" style="min-height:48px"></textarea>');
            input.value = getText(place);
            dialog({ title: S('duty_location_title'), body: input, buttons: [
                { text: 'Batal' },
                { text: 'OK', onClick: () => { if (input.value.trim()) setText(place, input.value.trim()); } },
            ] });
            setTimeout(() => input.focus(), 50);
        });
        // Foto langsung dari kamera (bukan galeri), sama seperti aplikasi.
        onClick(view, 'boxPhoto', async () => {
            const blob = await pickImage({ capture: 'environment' });
            if (!blob || !ctx.alive) return;
            ctx.photo = blob;
            setText(find(view, 'tvPhotoLabel'), S('photo_taken'));
        });
        Locator.current().then(fix => {
            if (!ctx.alive) return;
            const coords = find(view, 'tvGpsCoords');
            if (fix.error) setText(coords, S('msg_gps_failed'));
            else { ctx.gps = fix; setText(coords, S('duty_gps_value', fix.latitude, fix.longitude, fix.accuracy)); }
        });
        onClick(view, 'btnSubmit', async () => {
            if (!getText(place).trim()) return toast(S('msg_fill_place'));
            if (!ctx.photo) return toast(S('msg_take_photo'));
            if (!reason.value.trim()) return toast(S('msg_fill_form'));
            const form = new FormData();
            form.append('date', isoDate(new Date()));
            form.append('location_name', getText(place).trim());
            form.append('description', reason.value.trim() + (letter.value.trim() ? ` (Surat tugas: ${letter.value.trim()})` : ''));
            if (ctx.gps) { form.append('latitude', ctx.gps.latitude); form.append('longitude', ctx.gps.longitude); }
            form.append('foto', ctx.photo, 'tugas.jpg');
            const r = await api.createFieldDuty(form);
            if (r.ok) { toast(r.value.message); backTo('home'); } else showFailure(r);
        });
    },
});

defineScreen('facePhoto', { layout: 'fragment_face_photo', onReady(view) { onClick(view, 'btnShutter', () => replace('checkInSuccess')); } });
defineScreen('camera', { layout: 'fragment_camera', onReady(view) { onClick(view, 'btnShutter', () => back()); } });
