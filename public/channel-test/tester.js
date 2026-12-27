(() => {
    const storage = window.sessionStorage;
    const status = document.getElementById('status');
    const channels = document.getElementById('channels');

    function showLoginState() {
        if (channels) channels.hidden = !storage.getItem('channelTestToken');
    }

    const loginForm = document.getElementById('settings');
    if (loginForm) {
        const apiField = document.getElementById('api');
        const hostField = document.getElementById('host');
        const portField = document.getElementById('port');
        const keyField = document.getElementById('key');

        apiField.value = storage.getItem('channelTestApi') || apiField.value;
        hostField.value = storage.getItem('channelTestHost') || hostField.value;
        portField.value = storage.getItem('channelTestPort') || portField.value;
        keyField.value = storage.getItem('channelTestKey') || '';
        showLoginState();

        loginForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            status.textContent = 'جارٍ تسجيل الدخول...';

            const api = apiField.value.trim().replace(/\/+$/, '');
            const settings = {
                api,
                host: hostField.value.trim(),
                port: portField.value.trim(),
                key: keyField.value.trim(),
            };

            try {
                const response = await fetch(`${api}/api/v1/users/login`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({
                        email: document.getElementById('email').value,
                        password: document.getElementById('password').value,
                    }),
                });
                const result = await response.json();

                if (!response.ok || !result?.data?.token) {
                    throw new Error(result?.message || `فشل تسجيل الدخول (HTTP ${response.status})`);
                }

                storage.setItem('channelTestToken', result.data.token);
                storage.setItem('channelTestApi', settings.api);
                storage.setItem('channelTestHost', settings.host);
                storage.setItem('channelTestPort', settings.port);
                storage.setItem('channelTestKey', settings.key);
                document.getElementById('password').value = '';
                status.textContent = 'تم تسجيل الدخول. اختر قناة للاختبار.';
                showLoginState();
            } catch (error) {
                status.textContent = `خطأ: ${error.message}`;
            }
        });
        return;
    }

    const logElement = document.getElementById('log');
    const actions = document.getElementById('actions');
    if (!logElement || !actions) return;

    const token = storage.getItem('channelTestToken');
    const api = storage.getItem('channelTestApi') || window.location.origin;
    const host = storage.getItem('channelTestHost') || window.location.hostname;
    const port = storage.getItem('channelTestPort') || '8080';
    const key = storage.getItem('channelTestKey') || 'ecommerce-local-key';

    function log(message, data) {
        const timestamp = new Date().toLocaleTimeString();
        const detail = data === undefined ? '' : `\n${JSON.stringify(data, null, 2)}`;
        logElement.textContent += `[${timestamp}] ${message}${detail}\n\n`;
        logElement.scrollTop = logElement.scrollHeight;
    }

    if (!token || !api || !host || !port || !key) {
        log('أكمل تسجيل الدخول وإعدادات Reverb أولاً.');
        return;
    }

    const baseChannel = document.body.dataset.channel;
    const needsId = document.body.dataset.needsId === 'true';
    const orderMode = document.body.dataset.orderMode === 'true';
    const eventNames = (document.body.dataset.events || '').split(',').filter(Boolean);
    const orderDetails = document.getElementById('order-details');
    const liveStatusView = document.getElementById('live-order-status');
    let activeOrder = null;
    let socket;

    if (needsId) {
        const label = document.createElement('label');
        label.textContent = document.body.dataset.idLabel || 'معرّف المستخدم';
        const input = document.createElement('input');
        input.id = 'channel-id';
        input.type = 'number';
        input.min = '1';
        input.required = true;
        label.htmlFor = input.id;
        actions.append(label, input, document.createElement('br'));
    }

    const connect = document.createElement('button');
    connect.textContent = 'اتصال واشتراك';
    connect.addEventListener('click', start);
    const disconnect = document.createElement('button');
    disconnect.id = 'disconnect';
    disconnect.textContent = 'قطع الاتصال';
    disconnect.disabled = true;
    disconnect.addEventListener('click', () => socket?.close());
    actions.append(connect, disconnect);

    function getChannel() {
        if (orderMode) {
            if (!activeOrder?.id) throw new Error('حمّل الطلب أولاً للتعرف على معرّفه.');
            return `private-order.${activeOrder.id}`;
        }

        const id = needsId ? document.getElementById('channel-id').value.trim() : '';
        if (needsId && !id) throw new Error('أدخل المعرّف أولاً.');
        return `private-${baseChannel}${id}`;
    }

    async function loadOrder() {
        const orderId = document.getElementById('channel-id').value.trim();
        if (!orderId) throw new Error('أدخل معرّف الطلب أولاً.');

        const response = await fetch(`${api}/api/v1/orders/${encodeURIComponent(orderId)}`, {
            headers: {
                Authorization: `Bearer ${token}`,
                Accept: 'application/json',
            },
        });
        const result = await response.json().catch(() => null);

        if (!response.ok || !result?.data?.id) {
            throw new Error(result?.message || `تعذر جلب الطلب (HTTP ${response.status})`);
        }

        renderOrder(result.data);
    }

    function renderOrder(order) {
        activeOrder = order;
        if (!orderDetails) return;

        orderDetails.hidden = false;
        document.getElementById('order-id-value').textContent = order.id ?? '-';
        document.getElementById('order-status').textContent = order.status ?? '-';
        document.getElementById('order-total').textContent = order.total_amount ?? '-';
        document.getElementById('order-user').textContent = order.user_id ?? '-';
        document.getElementById('order-created').textContent = order.created_at ?? '-';
        document.getElementById('shipping-address').textContent = order.shipping_address
            ? JSON.stringify(order.shipping_address, null, 2)
            : 'غير متوفر';

        const itemsList = document.getElementById('order-items');
        const items = Array.isArray(order.items) ? order.items : [];
        itemsList.replaceChildren();
        document.getElementById('items-empty').hidden = items.length > 0;

        for (const item of items) {
            const row = document.createElement('li');
            const name = item.product_name || `المنتج ${item.product_id ?? ''}`;
            row.textContent = `${name} — الكمية: ${item.quantity ?? '-'}`;
            itemsList.append(row);
        }

        if (liveStatusView) {
            liveStatusView.textContent = `الحالة الحية: ${order.status ?? '-'}`;
        }
    }

    async function subscribe(channel, socketId) {
        const body = new URLSearchParams({ socket_id: socketId, channel_name: channel });
        const response = await fetch(`${api}/broadcasting/auth`, {
            method: 'POST',
            headers: {
                Authorization: `Bearer ${token}`,
                'Content-Type': 'application/x-www-form-urlencoded',
                Accept: 'application/json',
            },
            body,
        });

        if (!response.ok) {
            const detail = await response.text();
            throw new Error(`مصادقة القناة فشلت (HTTP ${response.status}): ${detail}`);
        }

        const result = await response.json();
        socket.send(JSON.stringify({
            event: 'pusher:subscribe',
            data: { auth: result.auth, channel },
        }));
        log(`تم إرسال طلب الاشتراك: ${channel}`);
    }

    function handleMessage(message) {
        let frame;
        try {
            frame = JSON.parse(message.data);
        } catch {
            log('وصلت رسالة غير مفهومة من WebSocket.');
            return;
        }

        let data = frame.data;
        if (typeof data === 'string') {
            try { data = JSON.parse(data); } catch { /* Keep the original text. */ }
        }

        if (frame.event === 'pusher:ping') {
            socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
            return;
        }
        if (frame.event === 'pusher:connection_established') {
            const socketId = data?.socket_id;
            if (!socketId) {
                log('اتصل WebSocket لكن لم يصل socket_id.', data);
                return;
            }
            log(`اتصل WebSocket. socket_id=${socketId}`);
            subscribe(getChannel(), socketId).catch((error) => log(error.message));
            return;
        }
        if (frame.event === 'pusher_internal:subscription_succeeded' || frame.event === 'pusher:subscription_succeeded') {
            log(`نجح الاشتراك في ${frame.channel || getChannel()}.`);
            return;
        }
        if (frame.event === 'pusher:subscription_error' || frame.event === 'pusher:error') {
            log(`خطأ بث: ${frame.event}`, data);
            return;
        }

        // التقاط حدث تحديث حالة الطلب لحظياً وعرضه بالواجهة
        if (frame.event === 'status.updated') {
            log(`✨ وصل الحدث المتوقع (status.updated):`, data);
            
            const updatedOrder = data?.order;
            if (!orderMode || !activeOrder || Number(updatedOrder?.id) !== Number(activeOrder.id)) {
                log('تجاهلت تحديثاً لطلب آخر أو لصفحة غير صفحة الطلب.', data);
                return;
            }

            if (updatedOrder.status) {
                activeOrder.status = updatedOrder.status;
                renderOrder(activeOrder);
            }
            log(`تم تحديث حالة الطلب رقم ${activeOrder.id} إلى ${activeOrder.status}.`);
            loadOrder().catch((error) => log(`تعذر إعادة جلب تفاصيل الطلب: ${error.message}`));
            return;
        }

        if (eventNames.includes(frame.event)) {
            log(`وصل الحدث المتوقع: ${frame.event}`, data);
            return;
        }
        log(`رسالة: ${frame.event}`, data);
    }

    async function start() {
        try {
            connect.disabled = true;
            if (orderMode) await loadOrder();

            const channel = getChannel();
            if (socket && socket.readyState < WebSocket.CLOSING) socket.close();

            const scheme = location.protocol === 'https:' ? 'wss' : 'ws';
            const url = `${scheme}://${host}:${port}/app/${encodeURIComponent(key)}?protocol=7&client=js&version=8.4.0&flash=false`;
            socket = new WebSocket(url);
            connect.disabled = true;
            disconnect.disabled = false;
            log(`جارٍ الاتصال بـ ${scheme}://${host}:${port} والاشتراك في ${channel}...`);

            socket.addEventListener('message', handleMessage);
            socket.addEventListener('open', () => log('تم فتح اتصال WebSocket.'));
            socket.addEventListener('error', () => log('فشل اتصال WebSocket؛ تحقق من تشغيل Reverb والمنفذ والمفتاح.'));
            socket.addEventListener('close', (event) => {
                connect.disabled = false;
                disconnect.disabled = true;
                log(`أُغلق الاتصال (code=${event.code}).`);
            });
        } catch (error) {
            connect.disabled = false;
            log(`خطأ: ${error.message}`);
        }
    }
})();