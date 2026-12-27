const CONFIG = Object.freeze({
    apiBase: '', // فارغة ليعتمد دومين الصفحة الحالي تلقائياً ويتجنب الـ CORS تماماً
    reverb: Object.freeze({
        host: 'localhost',
        port: 8080,
        scheme: 'http',
        key: 'pxy3cmjom7ftiaclvunt',
    }),
});

const TOKEN_KEY = 'channelTestToken';
const PAGE = document.body?.dataset?.page;
const API_ORIGIN = new URL(CONFIG.apiBase || window.location.origin);
const API_BASE = window.location.protocol === API_ORIGIN.protocol
    && window.location.port === API_ORIGIN.port
    ? ''
    : API_ORIGIN.origin;

const STATUS_LABELS = {
    pending: 'قيد الانتظار',
    paid: 'مدفوع',
    shipped: 'تم الشحن',
    completed: 'مكتمل',
    delivered: 'تم التوصيل',
    cancelled: 'ملغي',
};

const STATUS_STYLES = {
    pending: 'bg-amber-50 text-amber-700 ring-amber-600/20',
    paid: 'bg-violet-50 text-violet-700 ring-violet-600/20',
    shipped: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    completed: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    delivered: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    cancelled: 'bg-rose-50 text-rose-700 ring-rose-600/20',
};

function getElement(id) {
    return document.getElementById(id);
}

function requireElements(ids, pageName) {
    const missing = ids.filter((id) => !getElement(id));
    if (!missing.length) return true;

    console.error(`[${pageName}] Missing required DOM elements:`, missing);
    return false;
}

function getToken() {
    return sessionStorage.getItem(TOKEN_KEY);
}

function decodeToken(token) {
    try {
        const encoded = token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
        const padded = encoded.padEnd(Math.ceil(encoded.length / 4) * 4, '=');
        const bytes = Uint8Array.from(atob(padded), (character) => character.charCodeAt(0));
        return JSON.parse(new TextDecoder().decode(bytes));
    } catch {
        return {};
    }
}

function apiUrl(path) {
    return `${API_BASE}${path.startsWith('/') ? path : `/${path}`}`;
}

async function apiRequest(path, { auth = true, ...options } = {}) {
    const headers = {
        Accept: 'application/json',
        ...(options.headers || {}),
    };
    const token = getToken();

    if (auth && token) {
        headers.Authorization = `Bearer ${token}`;
    }

    let response;
    try {
        response = await fetch(apiUrl(path), { ...options, headers });
    } catch (error) {
        throw new Error(`تعذر الاتصال بـ API على ${API_ORIGIN.origin}: ${error.message}`);
    }

    const result = await response.json().catch(() => null);
    if (!response.ok) {
        throw new Error(result?.message || `فشل الطلب (HTTP ${response.status}).`);
    }
    if (!result) {
        throw new Error('استجابة API غير صالحة أو ليست بصيغة JSON.');
    }

    return result;
}

function showNotice(message, type = 'error') {
    const notice = getElement('notice');
    if (!notice) return;

    notice.textContent = message;
    notice.className = type === 'success'
        ? 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800'
        : 'rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700';
    notice.classList.remove('hidden');
}

function clearNotice() {
    getElement('notice')?.classList.add('hidden');
}

function statusLabel(status) {
    const normalized = String(status || '').toLowerCase();
    return STATUS_LABELS[normalized] || status || 'غير معروفة';
}

function statusClass(status) {
    const normalized = String(status || '').toLowerCase();
    return STATUS_STYLES[normalized] || 'bg-slate-100 text-slate-700 ring-slate-500/10';
}

function formatDate(value) {
    if (!value) return '—';

    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? String(value)
        : new Intl.DateTimeFormat('ar', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function formatAmount(value) {
    if (value === null || value === undefined || value === '') return '—';

    const amount = Number(value);
    return Number.isFinite(amount)
        ? new Intl.NumberFormat('ar', { maximumFractionDigits: 2 }).format(amount)
        : String(value);
}

function parseJson(value) {
    if (typeof value !== 'string') return value;
    try {
        return JSON.parse(value);
    } catch {
        return value;
    }
}

function unwrapOrder(value) {
    let result = parseJson(value);

    for (let depth = 0; depth < 5; depth += 1) {
        result = parseJson(result);
        if (!result || typeof result !== 'object') break;

        const order = parseJson(result.order);
        const data = parseJson(result.data);
        if (order && typeof order === 'object') {
            result = order;
        } else if (data && typeof data === 'object') {
            result = data;
        } else {
            break;
        }
    }

    return result;
}

function hasExpectedEvent(eventName, expected) {
    const normalized = String(eventName || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    if (expected === 'created') return normalized.includes('ordercreated');
    if (expected === 'status') return normalized.includes('statusupdated');
    return false;
}

function setConnectionState(message, state, page = 'dashboard') {
    const elements = page === 'order'
        ? { dot: getElement('detail-connection-dot'), label: getElement('detail-connection') }
        : { dot: getElement('connection-dot'), label: getElement('connection-label') };

    if (elements.label) elements.label.textContent = message;
    if (elements.dot) {
        const color = state === 'connected'
            ? 'bg-emerald-500'
            : state === 'error'
                ? 'bg-rose-500'
                : 'bg-amber-400';
        elements.dot.className = `h-2.5 w-2.5 rounded-full ${color}`;
    }

    console[state === 'error' ? 'error' : 'info'](`[Reverb:${page}] ${message}`);
}

function initLoginPage() {
    const required = ['login-form', 'login-button', 'login-error', 'email', 'password'];
    if (!requireElements(required, 'login')) return;

    const form = getElement('login-form');
    const button = getElement('login-button');
    const errorElement = getElement('login-error');
    const buttonLabel = button.querySelector('span');

    if (getToken()) {
        window.location.replace('dashboard.html');
        return;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        errorElement.classList.add('hidden');
        button.disabled = true;
        if (buttonLabel) buttonLabel.textContent = 'جارٍ التحقق...';

        try {
            const result = await apiRequest('/api/v1/users/login', {
                auth: false,
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    email: getElement('email').value.trim(),
                    password: getElement('password').value,
                }),
            });
            const token = result?.data?.token;
            if (!token) throw new Error('لم يتضمن رد تسجيل الدخول رمز المصادقة.');

            sessionStorage.setItem(TOKEN_KEY, token);
            window.location.assign('dashboard.html');
        } catch (error) {
            errorElement.textContent = error.message;
            errorElement.classList.remove('hidden');
        } finally {
            button.disabled = false;
            if (buttonLabel) buttonLabel.textContent = 'دخول إلى لوحة التحكم';
        }
    });
}

function connectRealtime({
    isAdmin,
    getOrderIds,
    onOrderCreated,
    onStatusUpdated,
    onState,
}) {
    let socket = null;
    let socketId = null;
    let connected = false;
    const subscribed = new Set();
    const pending = new Set();

    function updateState(message, state) {
        onState?.(message, state);
    }

    function send(event, data) {
        if (socket?.readyState !== WebSocket.OPEN) {
            console.warn(`[Reverb] Skipped "${event}" because the socket is not open.`);
            return false;
        }

        socket.send(JSON.stringify({ event, data }));
        return true;
    }

    async function subscribe(channel) {
        if (!connected || subscribed.has(channel) || pending.has(channel)) return;

        const token = getToken();
        if (!token) {
            updateState('انتهت جلسة الدخول؛ سجّل الدخول من جديد.', 'error');
            return;
        }

        pending.add(channel);
        console.info(`[Reverb] Authorizing subscription: ${channel}`);

        try {
            const body = new URLSearchParams({
                socket_id: socketId,
                channel_name: channel,
            });
            const response = await fetch(apiUrl('/broadcasting/auth'), {
                method: 'POST',
                headers: {
                    Authorization: `Bearer ${token}`,
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body,
            });
            const result = await response.json().catch(() => null);

            if (!response.ok || !result?.auth) {
                throw new Error(result?.message || `فشلت مصادقة القناة (HTTP ${response.status}).`);
            }

            if (send('pusher:subscribe', { auth: result.auth, channel })) {
                subscribed.add(channel);
                console.info(`[Reverb] Subscription request sent: ${channel}`);
            }
        } catch (error) {
            console.error(`[Reverb] Subscription failed for ${channel}:`, error);
            updateState(error.message, 'error');
        } finally {
            pending.delete(channel);
        }
    }

    function syncOrderChannels() {
        const orderChannels = new Set(
            (getOrderIds?.() || [])
                .filter((id) => id !== null && id !== undefined && String(id) !== '')
                .map((id) => `private-order.${id}`)
        );

        for (const channel of subscribed) {
            if (channel.startsWith('private-order.') && !orderChannels.has(channel)) {
                send('pusher:unsubscribe', { channel });
                subscribed.delete(channel);
                console.info(`[Reverb] Unsubscribed: ${channel}`);
            }
        }

        for (const channel of orderChannels) {
            subscribe(channel);
        }
    }

    function handleMessage(message) {
        let frame;
        try {
            frame = JSON.parse(message.data);
        } catch (error) {
            console.warn('[Reverb] Ignored invalid WebSocket frame:', error);
            return;
        }

        const data = parseJson(frame.data);
        console.debug('[Reverb] Message received:', frame.event, data);

        if (frame.event === 'pusher:ping') {
            send('pusher:pong', {});
            return;
        }

        if (frame.event === 'pusher:connection_established') {
            socketId = data?.socket_id;
            if (!socketId) {
                updateState('اتصل WebSocket دون معرّف جلسة صالح.', 'error');
                return;
            }

            connected = true;
            updateState('متصل بـ Reverb', 'connected');
            if (isAdmin) {
                subscribe('private-orders');
                subscribe('private-admin.dashboard');
            }
            syncOrderChannels();
            return;
        }

        if (frame.event === 'pusher:subscription_error' || frame.event === 'pusher:error') {
            const channel = frame.channel;
            if (channel) subscribed.delete(channel);
            updateState(data?.message || `تعذر الاشتراك في قناة البث (${channel || 'غير معروفة'}).`, 'error');
            return;
        }

        if (frame.event === 'pusher_internal:subscription_succeeded'
            || frame.event === 'pusher:subscription_succeeded') {
            if (frame.channel) console.info(`[Reverb] Subscribed: ${frame.channel}`);
            return;
        }

        const eventName = String(frame.event || '');
        const order = unwrapOrder(data);

        if (hasExpectedEvent(eventName, 'created')) {
            if (order?.id) {
                console.info('[Reverb] New order event:', order.id);
                onOrderCreated?.(order);
            }
            return;
        }

        if (hasExpectedEvent(eventName, 'status')) {
            if (order?.id) {
                console.info('[Reverb] Order status event:', order.id, order.status);
                onStatusUpdated?.(order);
            }
        }
    }

    function connect(force = false) {
        if (socket && socket.readyState < WebSocket.CLOSING) {
            if (!force) return;
            socket.close(1000, 'Reconnecting');
        }

        if (!CONFIG.reverb.key) {
            updateState('مفتاح Reverb غير موجود في إعدادات الواجهة.', 'error');
            return;
        }

        connected = false;
        socketId = null;
        subscribed.clear();
        pending.clear();

        const scheme = CONFIG.reverb.scheme === 'https' || window.location.protocol === 'https:'
            ? 'wss'
            : 'ws';
        const url = `${scheme}://${CONFIG.reverb.host}:${CONFIG.reverb.port}/app/${encodeURIComponent(CONFIG.reverb.key)}?protocol=7&client=js&version=8.4.0&flash=false`;
        updateState('جارٍ الاتصال بـ Reverb...', 'connecting');
        console.info(`[Reverb] Connecting to ${scheme}://${CONFIG.reverb.host}:${CONFIG.reverb.port}`);

        let activeSocket;
        try {
            activeSocket = new WebSocket(url);
        } catch (error) {
            updateState(`تعذر إنشاء اتصال WebSocket: ${error.message}`, 'error');
            return;
        }
        socket = activeSocket;

        activeSocket.addEventListener('open', () => {
            if (socket !== activeSocket) return;
            console.info('[Reverb] WebSocket connection opened.');
            updateState('تم فتح الاتصال؛ جارٍ التحقق من القنوات...', 'connecting');
        });
        activeSocket.addEventListener('message', (message) => {
            if (socket === activeSocket) handleMessage(message);
        });
        activeSocket.addEventListener('error', (error) => {
            if (socket !== activeSocket) return;
            console.error('[Reverb] WebSocket error:', error);
            updateState('تعذر فتح WebSocket. تحقق من Reverb والمنفذ 8080.', 'error');
        });
        activeSocket.addEventListener('close', (event) => {
            if (socket !== activeSocket) return;
            connected = false;
            socketId = null;
            subscribed.clear();
            pending.clear();
            console.warn(`[Reverb] WebSocket closed (code=${event.code}).`);
            updateState('انقطع اتصال البث. استخدم زر إعادة الاتصال للمحاولة مجدداً.', 'error');
        });
    }

    function disconnect() {
        if (socket && socket.readyState < WebSocket.CLOSING) {
            socket.close(1000, 'Page closed');
        }
    }

    return {
        connect: () => connect(),
        reconnect: () => connect(true),
        disconnect,
        syncOrderChannels,
    };
}

async function loadAllOrders() {
    const first = await apiRequest('/api/v1/orders?page=1');
    const paginator = first?.data;

    if (!Array.isArray(paginator?.data)) {
        throw new Error('شكل استجابة الطلبات غير متوقع.');
    }

    const orders = [...paginator.data];
    const lastPage = Math.max(1, Number(paginator.last_page) || 1);
    for (let page = 2; page <= lastPage; page += 1) {
        const result = await apiRequest(`/api/v1/orders?page=${page}`);
        if (!Array.isArray(result?.data?.data)) {
            throw new Error(`تعذر قراءة صفحة الطلبات رقم ${page}.`);
        }
        orders.push(...result.data.data);
    }

    const uniqueOrders = new Map(orders.map((order) => [String(order.id), order]));
    return [...uniqueOrders.values()].sort(
        (left, right) => new Date(right.created_at || 0) - new Date(left.created_at || 0)
    );
}

function initDashboardPage() {
    const required = [
        'welcome', 'role-badge', 'orders-caption', 'stat-total', 'stat-pending',
        'stat-shipped', 'stat-completed', 'orders-body', 'pagination-info',
        'page-number', 'prev-page', 'next-page', 'search-input', 'refresh-button',
        'logout-button', 'connection-dot', 'connection-label',
    ];
    if (!requireElements(required, 'dashboard')) return;

    const token = getToken();
    if (!token) {
        window.location.replace('index.html');
        return;
    }

    const claims = decodeToken(token);
    const isAdmin = String(claims.role || '').toLowerCase() === 'admin';
    const pageSize = 10;
    const state = {
        orders: [],
        page: 1,
        search: '',
        realtime: null,
    };

    getElement('welcome').textContent = claims.sub
        ? `مرحباً بك — الحساب رقم ${claims.sub}`
        : 'مرحباً بك في متابعة الطلبات';
    getElement('role-badge').textContent = isAdmin ? 'مسؤول النظام' : 'حساب العميل';
    getElement('orders-caption').textContent = isAdmin
        ? 'جميع طلبات النظام، مع استقبال الطلبات الجديدة مباشرة.'
        : 'طلبات حسابك فقط، مع تحديث حالتها مباشرة.';

    function filteredOrders() {
        const query = state.search.trim().toLowerCase();
        return query
            ? state.orders.filter((order) => String(order.id).toLowerCase().includes(query))
            : state.orders;
    }

    function visibleOrders() {
        const filtered = filteredOrders();
        const lastPage = Math.max(1, Math.ceil(filtered.length / pageSize));
        state.page = Math.min(Math.max(1, state.page), lastPage);
        const start = (state.page - 1) * pageSize;
        return filtered.slice(start, start + pageSize);
    }

    function renderStats() {
        getElement('stat-total').textContent = new Intl.NumberFormat('ar').format(state.orders.length);
        getElement('stat-pending').textContent = state.orders.filter((order) => order.status === 'pending').length;
        getElement('stat-shipped').textContent = state.orders.filter((order) => order.status === 'shipped').length;
        getElement('stat-completed').textContent = state.orders.filter(
            (order) => ['completed', 'delivered'].includes(order.status)
        ).length;
    }

    function renderTable() {
        const tbody = getElement('orders-body');
        const filtered = filteredOrders();
        const rows = visibleOrders();
        tbody.replaceChildren();

        if (!rows.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.className = 'px-6 py-14 text-center text-slate-500';
            cell.textContent = state.orders.length
                ? 'لا توجد طلبات مطابقة للبحث.'
                : 'لا توجد طلبات لعرضها.';
            row.append(cell);
            tbody.append(row);
        } else {
            for (const order of rows) {
                const row = document.createElement('tr');
                row.className = 'transition hover:bg-slate-50/80';

                const id = document.createElement('td');
                id.className = 'px-6 py-4 font-bold text-slate-900';
                id.textContent = `#${order.id}`;

                const customer = document.createElement('td');
                customer.className = 'px-6 py-4 text-slate-600';
                customer.textContent = isAdmin ? `مستخدم #${order.user_id ?? '—'}` : 'طلبك';

                const items = document.createElement('td');
                items.className = 'px-6 py-4 text-slate-600';
                const quantity = Array.isArray(order.items)
                    ? order.items.reduce((sum, item) => sum + Number(item.quantity || 0), 0)
                    : 0;
                items.textContent = `${quantity} قطعة`;

                const total = document.createElement('td');
                total.className = 'px-6 py-4 font-semibold text-slate-800';
                total.textContent = formatAmount(order.total_amount);

                const status = document.createElement('td');
                status.className = 'px-6 py-4';
                const badge = document.createElement('span');
                badge.className = `inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${statusClass(order.status)}`;
                badge.textContent = statusLabel(order.status);
                status.append(badge);

                const created = document.createElement('td');
                created.className = 'px-6 py-4 text-slate-500';
                created.textContent = formatDate(order.created_at);

                const details = document.createElement('td');
                details.className = 'px-6 py-4';
                const link = document.createElement('a');
                link.href = `order.html?id=${encodeURIComponent(String(order.id))}`;
                link.className = 'inline-flex items-center rounded-lg border border-indigo-200 px-3 py-2 text-xs font-semibold text-indigo-700 transition hover:border-indigo-600 hover:bg-indigo-50';
                link.textContent = 'تفاصيل / متابعة حية';
                details.append(link);

                row.append(id, customer, items, total, status, created, details);
                tbody.append(row);
            }
        }

        const from = filtered.length ? (state.page - 1) * pageSize + 1 : 0;
        const to = Math.min(state.page * pageSize, filtered.length);
        const lastPage = Math.max(1, Math.ceil(filtered.length / pageSize));
        getElement('pagination-info').textContent = `عرض ${from}–${to} من ${filtered.length} طلب`;
        getElement('page-number').textContent = `${state.page} / ${lastPage}`;
        getElement('prev-page').disabled = state.page <= 1;
        getElement('next-page').disabled = state.page >= lastPage;
        renderStats();
        state.realtime?.syncOrderChannels();
    }

    function mergeOrder(incoming) {
        if (!incoming?.id) return false;

        const index = state.orders.findIndex((order) => String(order.id) === String(incoming.id));
        if (index >= 0) {
            state.orders[index] = { ...state.orders[index], ...incoming };
        } else {
            state.orders.unshift(incoming);
        }

        state.orders.sort(
            (left, right) => new Date(right.created_at || 0) - new Date(left.created_at || 0)
        );
        return index < 0;
    }

    getElement('search-input').addEventListener('input', (event) => {
        state.search = event.target.value;
        state.page = 1;
        renderTable();
    });
    getElement('prev-page').addEventListener('click', () => {
        state.page -= 1;
        renderTable();
    });
    getElement('next-page').addEventListener('click', () => {
        state.page += 1;
        renderTable();
    });
    getElement('refresh-button').addEventListener('click', async () => {
        const button = getElement('refresh-button');
        button.disabled = true;
        try {
            state.orders = await loadAllOrders();
            renderTable();
            clearNotice();
        } catch (error) {
            showNotice(error.message);
        } finally {
            state.realtime?.reconnect();
            button.disabled = false;
        }
    });
    getElement('logout-button').addEventListener('click', async () => {
        try {
            await apiRequest('/api/v1/users/logout', { method: 'POST' });
        } catch (error) {
            console.warn('[API] Logout request failed; clearing the local session.', error);
        } finally {
            state.realtime?.disconnect();
            sessionStorage.removeItem(TOKEN_KEY);
            window.location.replace('index.html');
        }
    });

    state.realtime = connectRealtime({
        isAdmin,
        getOrderIds: () => state.orders.map((order) => order.id),
        onOrderCreated: (order) => {
            if (!mergeOrder(order)) return;
            state.page = 1;
            renderTable();
            showNotice(`وصل طلب جديد رقم #${order.id}.`, 'success');
        },
        onStatusUpdated: (order) => {
            if (!order?.id) return;
            mergeOrder(order);
            renderTable();
            showNotice(`تم تحديث حالة الطلب رقم #${order.id} إلى ${statusLabel(order.status)}.`, 'success');
        },
        onState: (message, stateName) => setConnectionState(message, stateName, 'dashboard'),
    });
    state.realtime.connect();
    window.addEventListener('beforeunload', state.realtime.disconnect, { once: true });

    loadAllOrders()
        .then((orders) => {
            const realtimeOrders = state.orders;
            state.orders = orders;
            realtimeOrders.forEach(mergeOrder);
            renderTable();
            clearNotice();
        })
        .catch((error) => {
            showNotice(error.message);
            const tbody = getElement('orders-body');
            tbody.replaceChildren();
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.className = 'px-6 py-14 text-center text-rose-600';
            cell.textContent = error.message;
            row.append(cell);
            tbody.append(row);
        });
}

function renderAddress(target, value) {
    if (!target) return;
    target.replaceChildren();

    let address = parseJson(value);
    if (typeof address === 'string') address = { العنوان: address };
    if (!address || typeof address !== 'object' || Array.isArray(address)) {
        const line = document.createElement('p');
        line.className = 'text-sm text-slate-500';
        line.textContent = address ? String(address) : 'لا يوجد عنوان شحن.';
        target.append(line);
        return;
    }

    const entries = Object.entries(address);
    if (!entries.length) {
        const line = document.createElement('p');
        line.className = 'text-sm text-slate-500';
        line.textContent = 'لا يوجد عنوان شحن.';
        target.append(line);
        return;
    }

    for (const [label, content] of entries) {
        const item = document.createElement('div');
        item.className = 'rounded-xl bg-slate-50 p-3';
        const heading = document.createElement('p');
        heading.className = 'text-xs font-semibold text-slate-500';
        heading.textContent = label;
        const text = document.createElement('p');
        text.className = 'mt-1 break-words text-sm font-medium text-slate-800';
        text.textContent = content === null || content === undefined ? '—' : String(content);
        item.append(heading, text);
        target.append(item);
    }
}

function renderOrderDetails(order, live = false) {
    const view = getElement('order-view');
    if (!view || !order?.id) return;

    view.classList.remove('hidden');
    getElement('order-subtitle').textContent = `الطلب رقم #${order.id}`;
    getElement('detail-order-id').textContent = `#${order.id}`;
    getElement('detail-user-id').textContent = `#${order.user_id ?? '—'}`;
    getElement('detail-created').textContent = formatDate(order.created_at);
    getElement('detail-total').textContent = formatAmount(order.total_amount);

    const status = getElement('detail-status');
    status.textContent = statusLabel(order.status);
    status.className = `rounded-full px-3 py-1.5 text-sm font-bold ring-1 ring-inset ${statusClass(order.status)}`;

    const items = Array.isArray(order.items) ? order.items : [];
    getElement('detail-items-count').textContent = `${items.length} نوع من المنتجات`;
    const rows = getElement('detail-items');
    rows.replaceChildren();

    if (!items.length) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 2;
        cell.className = 'py-8 text-center text-slate-500';
        cell.textContent = 'لا توجد تفاصيل منتجات في هذا الطلب.';
        row.append(cell);
        rows.append(row);
    } else {
        for (const item of items) {
            const row = document.createElement('tr');
            const name = document.createElement('td');
            name.className = 'py-4 pl-4 font-semibold text-slate-800';
            name.textContent = item.product_name || `المنتج #${item.product_id ?? '—'}`;
            const quantity = document.createElement('td');
            quantity.className = 'py-4 pl-4 text-slate-600';
            quantity.textContent = item.quantity ?? '—';
            row.append(name, quantity);
            rows.append(row);
        }
    }

    renderAddress(getElement('detail-address'), order.shipping_address);
    const liveMessage = getElement('live-update');
    if (liveMessage && live) {
        liveMessage.textContent = `تم تحديث حالة الطلب مباشرة إلى: ${statusLabel(order.status)}`;
        liveMessage.classList.remove('hidden');
    }
}

function initOrderPage() {
    const required = [
        'order-error', 'order-view', 'order-subtitle', 'detail-order-id', 'detail-user-id',
        'detail-created', 'detail-total', 'detail-status', 'detail-items-count',
        'detail-items', 'detail-address', 'detail-connection-dot', 'detail-connection',
        'detail-reconnect',
    ];
    if (!requireElements(required, 'order')) return;

    if (!getToken()) {
        window.location.replace('index.html');
        return;
    }

    const orderId = new URLSearchParams(window.location.search).get('id');
    const errorElement = getElement('order-error');
    if (!orderId) {
        errorElement.textContent = 'لم يتم تحديد رقم الطلب.';
        errorElement.classList.remove('hidden');
        return;
    }

    let realtime = null;
    getElement('detail-reconnect').addEventListener('click', () => realtime?.reconnect());

    apiRequest(`/api/v1/orders/${encodeURIComponent(orderId)}`)
        .then((result) => {
            const order = result?.data;
            if (!order?.id) throw new Error('لم يُرجع API تفاصيل الطلب المطلوبة.');

            renderOrderDetails(order);
            realtime = connectRealtime({
                isAdmin: false,
                getOrderIds: () => [order.id],
                onStatusUpdated: (updatedOrder) => {
                    if (String(updatedOrder.id) !== String(order.id)) return;
                    Object.assign(order, updatedOrder);
                    renderOrderDetails(order, true);
                },
                onState: (message, stateName) => setConnectionState(message, stateName, 'order'),
            });
            realtime.connect();
            window.addEventListener('beforeunload', realtime.disconnect, { once: true });
        })
        .catch((error) => {
            errorElement.textContent = error.message;
            errorElement.classList.remove('hidden');
            setConnectionState('تعذر تحميل الطلب.', 'error', 'order');
        });
}

if (PAGE === 'login') initLoginPage();
if (PAGE === 'dashboard') initDashboardPage();
if (PAGE === 'order') initOrderPage();