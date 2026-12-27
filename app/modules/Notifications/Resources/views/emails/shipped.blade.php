<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تأكيد الطلب</title>
</head>
<body style="font-family: Tahoma, sans-serif; background-color: #f4f7f6; padding: 20px; direction: rtl; text-align: right;">

    <div style="max-width: 600px; background: #ffffff; padding: 30px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05);">
        <h2 style="color: #4f46e5;">مرحباً بك،</h2>
        <p>يسعدنا إعلامك أن طلبك قيد التجهيز!</p>

        <div style="background: #f9fafb; padding: 15px; border-radius: 6px; border: 1px solid #e5e7eb; margin: 20px 0;">
            <p><strong>رقم الطلب:</strong> #{{ $order['id'] ?? '' }}</p>
            <p><strong>المبلغ الإجمالي:</strong> {{ $order['total_amount'] ?? '' }} ل.س</p>
            <p><strong>حالة الطلب:</strong> {{ $order['status'] ?? 'مُشحن' }}</p>
        </div>

        <p style="color: #6b7280; font-size: 14px;">شكراً لتسوقك معنا في متجرنا!</p>
    </div>

</body>
</html>
