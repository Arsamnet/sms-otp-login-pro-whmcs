# SMS OTP Login Pro for WHMCS

**Version:** 1.0.0  
**Author:** Arsam Net  
**Module ID:** `otp_login_pro`

Production baseline for secure WHMCS client authentication with mobile SMS OTP alongside the native email/password flow.

## امکانات نسخه ۱.۰.۰

- صفحه ورود یکپارچه و واکنش‌گرا با ورود پیامکی و ورود استاندارد WHMCS.
- ورود OTP فقط با شماره موبایل، AutoFill شش‌رقمی، Retry کنترل‌شده و کدهای خطای قابل رهگیری.
- ثبت‌نام امن کاربر جدید فقط پس از تأیید شماره و هدایت به تکمیل پروفایل.
- IPPanel، Kavenegar و Generic HTTPS، حالت Pattern/Lookup و پیامک عادی.
- Kavenegar VerifyLookup با token، token2، token3، token10 و token20.
- آرشیو پیامک، Delivery Check دستی، اعتبار Cache‌شده و Refresh دستی.
- تاریخچه فعالیت‌ها، Rate Limit، Idempotency، Hash شدن OTP و SSO رسمی WHMCS.
- ثبت Request/Response سرویس‌دهنده و رویدادهای کلیدی در WHMCS Module Log با Mask/Redact داده‌های حساس.
- مدیریت فارسی/انگلیسی، RTL کامل در فارسی، ارقام نمایشی فارسی و رابط Responsive.
- فرم پشتیبانی مدیریتی با ضمیمه فایل و ارسال از Mail Provider تنظیم‌شده WHMCS به `support@arsamnet.com`.
- آیکون‌های SVG محلی و بدون وابستگی شبکه‌ای.

## Logging

`ModuleLogger` از `logModuleCall()` استفاده می‌کند. وقتی Module Log در WHMCS فعال باشد، عملیات Provider (`send`, `balance`, `delivery_status`) و رویدادهای مهم Authentication/Admin/Support ثبت می‌شوند. API key، OTP، رمز عبور، موبایل کامل و ایمیل کامل پیش از ثبت حذف یا Mask می‌شوند. Logging هیچ‌گاه نباید مسیر اصلی ورود را متوقف کند.

## Language and digits

در زبان فارسی رابط افزونه فارسی و RTL است و متن‌های نمایشی به ارقام فارسی تبدیل می‌شوند. مقدار واقعی فیلدهای OTP/موبایل، شناسه‌ها و Payloadهای API تغییر نمی‌کنند. برای هر زبان غیر فارسی، افزونه از کاتالوگ انگلیسی استفاده می‌کند.

## Theme integration

افزونه فایل‌های قالب WHMCS را بازنویسی نمی‌کند. صفحه ورود به‌صورت Progressive Enhancement فرم Native قالب فعال را استفاده می‌کند. دایرکتوری قدیمی `templates/` در 1.0.0 حذف شده، چون هیچ Template مستقل Smarty در Runtime استفاده نمی‌شود.

## Support mail

درخواست پشتیبانی از `WHMCS\Mail\Message` و Mail Provider فعال WHMCS استفاده می‌کند، ضمیمه‌ها به Message اضافه می‌شوند و امضای متد `send()` در Runtime برای سازگاری Wrapperهای WHMCS بررسی می‌شود. نتیجه موفق/ناموفق و نوع Signature انتخاب‌شده در Module Log ثبت می‌شود.

## Installation

محتویات `modules/addons/otp_login_pro/` را در همان مسیر WHMCS قرار دهید، سپس از **System Settings → Addon Modules** افزونه را فعال و سطح دسترسی مدیران را تنظیم کنید.

## Source vs public release

پروژه منبع شامل تست‌ها، docs و scripts است. بسته عمومی در `dist/sms-otp-login-pro-for-whmcs-v1.0.0.zip` فقط فایل‌های لازم برای Runtime به‌همراه README و CHANGELOG را دارد.

## Font packaging note

Runtime هیچ فونتی را از اینترنت فراخوانی نمی‌کند و از `Vazirmatn`/`Vazir` نصب‌شده روی سیستم یا فونت قالب فعال با fallback امن استفاده می‌کند. برای توزیع تجاری می‌توان فایل‌های دارای مجوز Vazirmatn را در مرحله بسته‌بندی داخلی سازمان به `assets/fonts/` اضافه و `@font-face` را به آن مسیر متصل کرد.
