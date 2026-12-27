# Ecommerce API

واجهة برمجية لتطبيق تجارة إلكترونية مبنية باستخدام Laravel 12 وPHP 8.2. يدعم المشروع المصادقة عبر JWT، إدارة التصنيفات والمنتجات والطلبات، المخزون كخدمة منفصلة، الطوابير عبر RabbitMQ، الإشعارات والبريد الإلكتروني، الوقت الحقيقي عبر Laravel Reverb، والتوسّع الأفقي بواسطة Docker وNginx وRedis وMySQL.

## المميزات

- تسجيل المستخدمين وتسجيل الدخول وتسجيل الخروج باستخدام JWT.
- إدارة التصنيفات والمنتجات، مع رفع صور المنتجات.
- إنشاء الطلبات وتحديث حالاتها ومتابعتها.
- التحقق من المخزون وحجزه عبر خدمة Inventory منفصلة باستخدام REST/gRPC.
- RabbitMQ للمهام الخلفية مع Workers متعددة وDead Letter Queue.
- إرسال إيميلات تأكيد الطلب عبر طوابير العمل.
- بث أحداث الطلبات والتنبيهات باستخدام Laravel Reverb.
- تتبع الطلبات عبر Correlation/Trace IDs واستجابات API موحّدة.
- بنية Modular Monolith بحيث يكون لكل نطاق مزوده ومساراته ونموذجه ومهاجراته الخاصة.
- بيئة توسيع أفقي جاهزة عبر Docker Compose وNginx Load Balancer.
- Prometheus وGrafana لمراقبة النظام.

## التقنيات

- Laravel 12
- PHP 8.2+
- MySQL 8
- Redis
- RabbitMQ
- Laravel Reverb وLaravel Echo
- JWT Auth
- Docker وDocker Compose
- Nginx
- Prometheus وGrafana
- Firebase وKreait `laravel-firebase`
- Vite وTailwind CSS
- PHPUnit

## بنية المشروع

```text
app/
  Console/          أوامر الصيانة
  Grpc/             ملفات Inventory التي تم توليدها عبر gRPC
  Http/Middleware/  التتبع، رؤوس الأمان، ومعالجة المثيل
  Services/         عملاء خدمة المخزون
  modules/
    Users/          المستخدمون والمصادقة
    Categories/     التصنيفات
    Products/       المنتجات والخدمات
    Orders/         الطلبات والأحداث
    Notifications/  الإشعارات والبريد
config/             إعدادات Laravel
routes/             مسارات Web وBroadcast والأوامر
tests/              اختبارات Unit وFeature
compose.yaml        بيئة Sail الأساسية
docker-compose.scalability.yml
                    بيئة التوسع والمراقبة
```

## المتطلبات

- PHP 8.2 أو أحدث
- Composer 2
- Node.js 20 أو أحدث وnpm
- Docker وDocker Compose
- MySQL 8 عند التشغيل بدون Docker
- Redis وRabbitMQ عند استخدام المميزات المقابلة

## الإعداد والتشغيل

### 1. استنساخ المشروع

```bash
git clone https://github.com/LithQabalan/Ecommerce.git
cd Ecommerce
```

### 2. إعداد متغيرات البيئة

```bash
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
```

لا ترفع ملف `.env` ولا ملفات النسخ الاحتياطي أو مفاتيح الخدمات إلى GitHub.

متغيرات رئيسية يجب مراجعتها قبل التشغيل:

| المتغير | الوظيفة |
|---|---|
| `APP_URL` | عنوان التطبيق الأساسي |
| `DB_CONNECTION` | نوع قاعدة البيانات |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | اتصال قاعدة البيانات |
| `DB_WRITE_HOST`, `DB_READ_HOST` | الكتابة والقراءة عند استخدام Replication |
| `REDIS_HOST`, `REDIS_PORT` | إعداد Redis |
| `QUEUE_CONNECTION` | واجهة الطوابير، مثل `rabbitmq` أو `database` |
| `RABBITMQ_HOST`, `RABBITMQ_PORT`, `RABBITMQ_USER`, `RABBITMQ_PASSWORD`, `RABBITMQ_QUEUE` | اتصال RabbitMQ |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | إعداد Laravel Reverb |
| `INVENTORY_SERVICE_URL` | عنوان خدمة المخزون |
| `JWT_SECRET` | سر توقيع رموز JWT |
| `MAIL_*` | إعداد البريد الإلكتروني |

### 3. تثبيت الاعتمادات

```bash
composer install
npm install
npm run build
```

### 4. تنفيذ المهاجرات

```bash
php artisan migrate
php artisan storage:link
```

### 5. تشغيل التطبيق محليًا

```bash
php artisan serve
php artisan queue:work
php artisan reverb:start
npm run dev
```

أو تشغيل خادم التطوير الكامل الذي يعرفه Laravel:

```bash
composer run dev
```

المشروع الافتراضي يعمل على `http://localhost:8000` عند استخدام بيئة Docker.

## التشغيل باستخدام Laravel Sail

```bash
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
docker compose up -d --build
docker compose exec laravel.test php artisan migrate
docker compose exec laravel.test php artisan storage:link
```

الخدمات المتاحة:

- التطبيق: `http://localhost`
- Reverb: `ws://localhost:8080`
- MySQL: المنفذ الخارجي `3309`
- Redis: المنفذ الخارجي `6379`
- Mailpit: `http://localhost:8025`

## بيئة التوسع والمراقبة

ملف `docker-compose.scalability.yml` يشغّل عدة نسخ من التطبيق، ثلاث نسخ للـ Workers، RabbitMQ، Nginx، Redis، MySQL للكتابة والقراءة، خدمة المخزون، Prometheus وGrafana.

قبل تشغيلها أضف المتغيرات الحساسة إلى ملف `.env`، ثم نفّذ:

```bash
docker compose -f docker-compose.scalability.yml up -d --build
```

الخدمات الرئيسية:

- التطبيق عبر Load Balancer: `http://localhost:8000`
- RabbitMQ Management: `http://localhost:15673`
- خدمة المخزون: `http://localhost:8001`
- Prometheus: `http://localhost:9090`
- Grafana: `http://localhost:3000`
- Reverb: `ws://localhost:8080`

غيّر كلمات مرور Grafana وRabbitMQ وقاعدة البيانات وReverb قبل أي نشر علني أو اختباري.

## نقاط API

جميع المسارات الأساسية تستخدم البادئة `/api/v1`.

| الطريقة | المسار | الوصف |
|---|---|---|
| `POST` | `/api/v1/users/register` | إنشاء حساب |
| `POST` | `/api/v1/users/login` | تسجيل الدخول والحصول على JWT |
| `POST` | `/api/v1/users/logout` | تسجيل الخروج |
| `GET` | `/api/v1/categories` | جلب التصنيفات |
| `POST` | `/api/v1/categories` | إضافة تصنيف |
| `PATCH` | `/api/v1/categories/{id}` | تعديل تصنيف |
| `DELETE` | `/api/v1/categories/{id}` | حذف تصنيف |
| `GET` | `/api/v1/products` | جلب المنتجات |
| `POST` | `/api/v1/products` | إضافة منتج للمسؤولين |
| `PATCH` | `/api/v1/products/{id}` | تعديل منتج للمسؤولين |
| `DELETE` | `/api/v1/products/{id}` | حذف منتج للمسؤولين |
| `POST` | `/api/v1/orders` | إنشاء طلب |
| `GET` | `/api/v1/orders` | جلب الطلبات |
| `GET` | `/api/v1/orders/{order}` | جلب طلب محدد |
| `PATCH` | `/api/v1/orders/{order}` | تحديث حالة الطلب للمسؤولين |

المسارات المحمية تتطلب:

```http
Authorization: Bearer <JWT_TOKEN>
```

مصدر هذه المسارات موجود في مجلدات `app/modules/*/Routes`.

## القنوات الحقيقية

- `order.{orderId}`: صاحب الطلب أو مسؤول، حسب صلاحيات القناة.
- `admin.dashboard`: المستخدمون ذوو الدور `admin` فقط.
- `App.Models.User.{id}`: قناة خاصة بالمستخدم.

## الاختبارات

```bash
php artisan test
```

أو:

```bash
composer test
```

المشروع يحتوي اختبارات للفئات، المخزون، الطوابيب، المراقبة، والبث.

## الأوامر المفيدة

```bash
php artisan migrate
php artisan migrate:fresh --seed
php artisan queue:work rabbitmq --tries=3
php artisan reverb:start --host=0.0.0.0 --port=8080
php artisan orders:recover-dlq
php artisan optimize
php artisan test
```

## الملاحظات عند الرفع على GitHub

تأكد من عدم رفع العناصر التالية:

- `.env` ومفاتيح الأسرار
- مجلدات `vendor/` و`node_modules/`
- ملفات قواعد البيانات والنسخ الاحتياطية
- ملفات السجلات والتغطية والـ IDE
- كلمات مرور Grafana وRabbitMQ وSMTP وقاعدة البيانات
- مفاتيح Firebase أو مفاتيح API الخاصة بالخدمات الخارجية

إذا كانت أسرار موجودة في هذا المشروع أو Git بالفعل، قم بتدويرها وإلغائها ثم قم بتنظيف تاريخ Git عند الضرورة.

## الترخيص

المشروع مبني على Laravel؛ راجع ترخيص Laravel في [Laravel](https://laravel.com). يمكن تحديد ترخيص هذا المشروع في الإصدارات المستقبلية عبر إضافة ملف `LICENSE`.
