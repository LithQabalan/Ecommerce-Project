import '../css/channel-test.css';

const CONFIG = __CHANNEL_TEST_CONFIG__;
const TOKEN_KEY = 'channelTestToken';
const PAGE = document.body.dataset.page;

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

function escapePath(value) {
    return encodeURIComponent(String(value));
}

function getToken() {
    return sessionStorage.getItem(TOKEN_KEY);
}

async function apiRequest(path, { auth = true, ...options } = {}) {
    const headers = {
        Accept: 'application/json',
        ...(options.headers || {}),
    };

    if (auth && getToken()) {
        headers.Authorization = `Bearer ${getToken()}`;
    }

    const response = await fetch(`${CONFIG.apiBase.replace(/\/+$/, '')}${path}`, {
        ...options,
        headers,
    });
    const result = await response.json().catch(() => null);

    if (!response.ok) {
        const message = result?.message || `فشل الطلب (HTTP ${response.status})`;
        throw new Error(message);
    }

    if (!result) {
        throw new Error('استجابة API غير صالحة.');
    }

    return result;
}

function showNotice(message, type = 'error') {
    const element = document.getElementById('notice');
    if (!element) return;

    element.textContent = message;
    element.className = type === 'success'
        ? 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800'
        : 'rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700';
    element.classList.remove('hidden');
}

function clearNotice() {
    const element = document.getElementById('notice');
    if (element) element.classList.add('hidden');
}

function statusLabel(status) {
    return STATUS_LABELS[String(status || '').toLowerCase()] || status || 'غير معروفة';
}

function statusClass(status) {
    return STATUS_STYLES[String(status || '').toLowerCase()] || 'bg-slate-100 text-slate-700 ring-slate-500/10';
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

function unwrapOrder(data) {
    return data?.order || data?.data?.order || data?.data || data;
}

function parseFrameData(value) {
    if (typeof value !== 'string') return value;
    try {
        return JSON.parse(value);
    } catch {
        return value;
    }
}

function initLoginPage() {
    const form = document.getElementById('login-form');
    const button = document.getElementById('login-button');
    const error = document.getElementById('login-error');

    if (getToken()) {
        window.location.replace('dashboard.html');
        return;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        error.classList.add('hidden');
        button.disabled = true;
        button.querySelector('span').textContent = 'جارٍ التحقق...';

        try {
            const result = await apiRequest('/api/v1/users/login', {
                auth: false,
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    email: document.getElementById('email').value.trim(),
                    password: document.getElementById('password').value,
                }),
            });

            const token = result?.data?.token;
            if (!token) throw new Error('لم يتضمن رد تسجيل الدخول رمز المصادقة.');

            sessionStorage.setItem(TOKEN_KEY, token);
            sessionStorage.setItem('channelTestApi', CONFIG.apiBase);
            sessionStorage.setItem('channelTestHost', CONFIG.reverb.host);
            sessionStorage.setItem('channelTestPort', String(CONFIG.reverb.port));
            sessionStorage.setItem('channelTestKey', CONFIG.reverb.key);
            window.location.assign('dashboard.html');
        } catch (loginError) {
            error.textContent = loginError.message;
            error.classList.remove('hidden');
        } finally {
            button.disabled = false;
            button.querySelector('span').textContent = 'دخول إلى لوحة التحكم';
        }
    });
}

function connectRealtime({ isAdmin, getOrderIds, onOrderCreated, onStatusUpdated, onState }) {
    let socket;
    let socketId;
    let connected = false;
    const subscribed = new Set();
    const pending = new Set();

    function setState(label, state) {
        onState?.(label, state);
    }

    function send(event, data) {
        if (socket?.readyState === WebSocket.OPEN) {
            socket.send(JSON.stringify({ event, data }));
        }
    }

    async function subscribe(channel) {
        if (!connected || subscribed.has(channel) || pending.has(channel)) return;
        pending.add(channel);

        try {
            const body = new URLSearchParams({
                socket_id: socketId,
                channel_name: channel,
            });
            const response = await fetch(`${CONFIG.apiBase.replace(/\/+$/, '')}/broadcasting/auth`, {
                method: 'POST',
                headers: {
                    Authorization: `Bearer ${getToken()}`,
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body,
            });
            const result = await response.json().catch(() => null);

            if (!response.ok || !result?.auth) {
                throw new Error(result?.message || `رفضت مصادقة القناة (HTTP ${response.status}).`);
            }

            send('pusher:subscribe', { auth: result.auth, channel });
            subscribed.add(channel);
        } catch (error) {
            setState(error.message, 'error');
        } finally {
            pending.delete(channel);
        }
    }

    function syncOrderChannels() {
        const desired = new Set((getOrderIds?.() || []).map((id) => `private-order.${id}`));

        for (const channel of subscribed) {
            if (channel.startsWith('private-order.') && !desired.has(channel)) {
                send('pusher:unsubscribe', { channel });
                subscribed.delete(channel);
            }
        }

        for (const channel of desired) subscribe(channel);
    }

    function handleMessage(message) {
        let frame;
        try {
            frame = JSON.parse(message.data);
        } catch {
            return;
        }

        const data = parseFrameData(frame.data);

        if (frame.event === 'pusher:ping') {
            send('pusher:pong', {});
            return;
        }

        if (frame.event === 'pusher:connection_established') {
            socketId = data?.socket_id;
            if (!socketId) {
                setState('اتصل WebSocket دون معرّف جلسة صالح.', 'error');
                return;
            }

            connected = true;
            setState('متصل بـReverb', 'connected');
            if (isAdmin) subscribe('private-admin.dashboard');
            syncOrderChannels();
            return;
        }

        if (frame.event === 'pusher:error' || frame.event === 'pusher:subscription_error') {
            const message = data?.message || 'تعذر الاتصال بقناة البث.';
            setState(message, 'error');
            return;
        }

        if (frame.event === 'pusher_internal:subscription_succeeded') {
            return;
        }

        if (frame.event === 'order.created') {
            if (isAdmin) onOrderCreated?.(unwrapOrder(data));
            return;
        }

        if (frame.event === 'status.updated') {
            onStatusUpdated?.(unwrapOrder(data));
        }
    }

    function connect(force = false) {
        if (!CONFIG.reverb.key) {
            setState('مفتاح Reverb غير مهيأ في إعدادات البناء.', 'error');
            return;
        }

        if (socket && socket.readyState < WebSocket.CLOSING) {
            if (!force) return;
            const previousSocket = socket;
            socket = null;
            previousSocket.close();
        }

        const protocol = CONFIG.reverb.scheme || (window.location.protocol === 'https:' ? 'https' : 'http');
        const scheme = protocol === 'https' ? 'wss' : 'ws';
        const host = CONFIG.reverb.host || window.location.hostname;
        const url = `${scheme}://${host}:${CONFIG.reverb.port}/app/${encodeURIComponent(CONFIG.reverb.key)}?protocol=7&client=js&version=8.4.0&flash=false`;
        const activeSocket = new WebSocket(url);
        socket = activeSocket;

        activeSocket.addEventListener('open', () => setState('تم فتح اتصال WebSocket؛ جارٍ التحقق من القنوات...', 'connecting'));
        activeSocket.addEventListener('message', (message) => {
            if (socket === activeSocket) handleMessage(message);
        });
        activeSocket.addEventListener('error', () => setState('تعذر فتح WebSocket. تحقق من خادم Reverb.', 'error'));
        activeSocket.addEventListener('close', () => {
            if (socket !== activeSocket) return;
            connected = false;
            socketId = null;
            subscribed.clear();
            pending.clear();
            setState('انقطع اتصال البث. استخدم زر التحديث لإعادة المحاولة.', 'error');
        });
    }

    return {
        connect: () => connect(),
        reconnect: () => connect(true),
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

    const unique = new Map(orders.map((order) => [String(order.id), order]));
    return [...unique.values()].sort((a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0));
}

function initDashboardPage() {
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
        isAdmin,
        realtime: null,
    };

    document.getElementById('welcome').textContent = claims.sub
        ? `مرحباً بك — الحساب رقم ${claims.sub}`
        : 'مرحباً بك في متابعة الطلبات';
    document.getElementById('role-badge').textContent = isAdmin ? 'مسؤول النظام' : 'حساب العميل';
    document.getElementById('orders-caption').textContent = isAdmin
        ? 'جميع طلبات النظام، مع استقبال الطلبات الجديدة مباشرة.'
        : 'طلبات حسابك فقط، مع تحديث حالتها مباشرة.';

    function filteredOrders() {
        const query = state.search.trim().toLowerCase();
        if (!query) return state.orders;
        return state.orders.filter((order) => String(order.id).toLowerCase().includes(query));
    }

    function visibleOrders() {
        const filtered = filteredOrders();
        const lastPage = Math.max(1, Math.ceil(filtered.length / pageSize));
        state.page = Math.min(state.page, lastPage);
        const start = (state.page - 1) * pageSize;
        return filtered.slice(start, start + pageSize);
    }

    function renderStats() {
        document.getElementById('stat-total').textContent = new Intl.NumberFormat('ar').format(state.orders.length);
        document.getElementById('stat-pending').textContent = state.orders.filter((order) => order.status === 'pending').length;
        document.getElementById('stat-shipped').textContent = state.orders.filter((order) => order.status === 'shipped').length;
        document.getElementById('stat-completed').textContent = state.orders.filter((order) => ['completed', 'delivered'].includes(order.status)).length;
    }

    function renderTable() {
        const tbody = document.getElementById('orders-body');
        const filtered = filteredOrders();
        const rows = visibleOrders();
        tbody.replaceChildren();

        if (!rows.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.className = 'px-6 py-14 text-center text-slate-500';
            cell.textContent = state.orders.length ? 'لا توجد طلبات مطابقة للبحث.' : 'لا توجد طلبات لعرضها.';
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
                const itemCount = Array.isArray(order.items) ? order.items.reduce((sum, item) => sum + Number(item.quantity || 0), 0) : 0;
                items.textContent = `${itemCount} قطعة`;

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
                link.href = `order.html?id=${escapePath(order.id)}`;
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
        document.getElementById('pagination-info').textContent = `عرض ${from}–${to} من ${filtered.length} طلب`;
        document.getElementById('page-number').textContent = `${state.page} / ${lastPage}`;
        document.getElementById('prev-page').disabled = state.page <= 1;
        document.getElementById('next-page').disabled = state.page >= lastPage;
        renderStats();
        state.realtime?.syncOrderChannels();
    }

    function mergeOrder(incoming) {
        if (!incoming?.id) return;
        const index = state.orders.findIndex((order) => String(order.id) === String(incoming.id));
        if (index >= 0) {
            state.orders[index] = { ...state.orders[index], ...incoming };
        } else {
            state.orders.unshift(incoming);
        }
        state.orders.sort((a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0));
    }

    function updateConnection(message, stateName) {
        const label = document.getElementById('connection-label');
        const dot = document.getElementById('connection-dot');
        label.textContent = message;
        dot.className = `h-2.5 w-2.5 rounded-full ${
            stateName === 'connected' ? 'bg-emerald-500' : stateName === 'error' ? 'bg-rose-500' : 'bg-amber-400'
        }`;

        if (stateName === 'error') showNotice(message);
        else if (stateName === 'connected') clearNotice();
    }

    document.getElementById('search-input').addEventListener('input', (event) => {
        state.search = event.target.value;
        state.page = 1;
        renderTable();
    });
    document.getElementById('prev-page').addEventListener('click', () => {
        state.page -= 1;
        renderTable();
    });
    document.getElementById('next-page').addEventListener('click', () => {
        state.page += 1;
        renderTable();
    });
    document.getElementById('refresh-button').addEventListener('click', async () => {
        const button = document.getElementById('refresh-button');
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
    document.getElementById('logout-button').addEventListener('click', async () => {
        try {
            await apiRequest('/api/v1/users/logout', { method: 'POST' });
        } catch {
            // The local session is cleared even if the API token has already expired.
        }
        sessionStorage.clear();
        window.location.replace('index.html');
    });

    loadAllOrders().then((orders) => {
        state.orders = orders;
        renderTable();
        state.realtime = connectRealtime({
            isAdmin,
            getOrderIds: () => (isAdmin ? visibleOrders() : state.orders).map((order) => order.id),
            onOrderCreated: (order) => {
                if (!order?.id) return;
                mergeOrder(order);
                state.page = 1;
                renderTable();
                showNotice(`وصل طلب جديد رقم #${order.id}.`, 'success');
            },
            onStatusUpdated: (order) => {
                if (!order?.id) return;
                const exists = state.orders.some((item) => String(item.id) === String(order.id));
                if (!exists) return;
                mergeOrder(order);
                renderTable();
            },
            onState: updateConnection,
        });
        state.realtime.connect();
    }).catch((error) => {
        showNotice(error.message);
        const tbody = document.getElementById('orders-body');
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
    target.replaceChildren();
    let address = value;
    if (typeof address === 'string') {
        try { address = JSON.parse(address); } catch { address = { العنوان: address }; }
    }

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
    document.getElementById('order-view').classList.remove('hidden');
    document.getElementById('order-subtitle').textContent = `الطلب رقم #${order.id}`;
    document.getElementById('detail-order-id').textContent = `#${order.id}`;
    document.getElementById('detail-user-id').textContent = `#${order.user_id ?? '—'}`;
    document.getElementById('detail-created').textContent = formatDate(order.created_at);
    document.getElementById('detail-total').textContent = formatAmount(order.total_amount);

    const status = document.getElementById('detail-status');
    status.textContent = statusLabel(order.status);
    status.className = `rounded-full px-3 py-1.5 text-sm font-bold ring-1 ring-inset ${statusClass(order.status)}`;

    const items = Array.isArray(order.items) ? order.items : [];
    document.getElementById('detail-items-count').textContent = `${items.length} نوع من المنتجات`;
    const rows = document.getElementById('detail-items');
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

    renderAddress(document.getElementById('detail-address'), order.shipping_address);
    const liveMessage = document.getElementById('live-update');
    if (live) {
        liveMessage.textContent = `تم تحديث حالة الطلب مباشرة إلى: ${statusLabel(order.status)}`;
        liveMessage.classList.remove('hidden');
    }
}

function initOrderPage() {
    const token = getToken();
    if (!token) {
        window.location.replace('index.html');
        return;
    }

    const orderId = new URLSearchParams(window.location.search).get('id');
    const error = document.getElementById('order-error');
    if (!orderId) {
        error.textContent = 'لم يتم تحديد رقم الطلب.';
        error.classList.remove('hidden');
        return;
    }

    function updateConnection(message, stateName) {
        document.getElementById('detail-connection').textContent = message;
        document.getElementById('detail-connection-dot').className = `h-2.5 w-2.5 rounded-full ${
            stateName === 'connected' ? 'bg-emerald-500' : stateName === 'error' ? 'bg-rose-500' : 'bg-amber-400'
        }`;
    }

    let realtime;
    document.getElementById('detail-reconnect').addEventListener('click', () => realtime?.reconnect());

    apiRequest(`/api/v1/orders/${escapePath(orderId)}`).then((result) => {
        const order = result?.data;
        if (!order?.id) throw new Error('لم يُرجع API تفاصيل الطلب المطلوبة.');
        renderOrderDetails(order);

        realtime = connectRealtime({
            isAdmin: false,
            getOrderIds: () => [order.id],
            onStatusUpdated: (updatedOrder) => {
                if (String(updatedOrder?.id) !== String(order.id)) return;
                Object.assign(order, updatedOrder);
                renderOrderDetails(order, true);
            },
            onState: updateConnection,
        });
        realtime.connect();
    }).catch((loadError) => {
        error.textContent = loadError.message;
        error.classList.remove('hidden');
        updateConnection('تعذر تحميل الطلب.', 'error');
    });
}

if (PAGE === 'login') initLoginPage();
if (PAGE === 'dashboard') initDashboardPage();
if (PAGE === 'order') initOrderPage();
