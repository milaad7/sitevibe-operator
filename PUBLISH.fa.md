# انتشار SiteVibe Operator در GitHub

نام پیشنهادی مخزن `sitevibe-operator` است. این توضیح کوتاه برای بخش About آماده است.

> Self-hosted MCP server for WordPress with per-site identity, reviewed changes, WooCommerce and Elementor tools.

موضوع‌های پیشنهادی مخزن `wordpress-plugin`، `mcp-server`، `woocommerce`، `elementor`، `chatgpt`، `claude` و `gemini-cli` هستند.

1. در GitHub مخزنی از نوع Public بسازید. مجوز GPL و README داخل سورس هستند. فایل ZIP سورس را در پوشه‌ای خالی استخراج کنید. در ریشه باید README.md، LICENSE و پوشه‌های sitevibe، tools، tests و .github دیده شوند.
2. در GitHub Desktop پوشهٔ استخراج‌شده را به یک مخزن Git تبدیل کنید، فایل‌ها را مرور و یک commit بسازید. آن را به مخزن عمومی وصل کنید و push کنید. اگر از رابط وب استفاده می‌کنید، فایل‌های استخراج‌شده را بارگذاری کنید و وجود `.gitignore` و `.github/workflows/check.yml` را در مخزن بررسی کنید. خروجی dist از Git کنار گذاشته شده است.
3. بررسی GitHub Actions را در تب Actions ببینید. در Settings مخزن، Private vulnerability reporting را فعال کنید تا مسیر گزارش در SECURITY.md کار کند.
4. از Releases → Draft a new release تگ `v0.5.0` و عنوان `SiteVibe Operator 0.5.0` را انتخاب کنید. فایل `sitevibe-0.5.0.zip` را به عنوان فایل نصب پیوست کنید. در صورت تمایل فایل `sitevibe-source-0.5.0.zip` را هم قرار دهید. فایل‌های Source code خودکار GitHub برای توسعه هستند. فایل نصب را با همان نام مشخص معرفی کنید.
5. پیش‌نمایش README و لینک‌ها را ببینید. پس از انتشار، فایل نصب پیوست را از همان Release بگیرید و روی یک وردپرس آزمایشی نصب کنید. برای ساخت دوبارهٔ فایل‌ها `python tools/package.py` را در ریشه اجرا کنید.

## متن آمادهٔ Release

SiteVibe Operator 0.5.0 adds Elementor Pro Theme Builder tools for native widgets, layout edits, display conditions and draft publication. Integration failures can be traced using a reference in WordPress. It includes an in-dashboard connection guide for ChatGPT, Claude and Gemini CLI. Each site generates its own client settings and identity check. The dashboard ships in English, Persian, Spanish and German. All write requests now require the exact target site. Existing connections can refresh their tool list after upgrading. Install the attached sitevibe-0.5.0.zip using Plugins → Add New → Upload Plugin.

## ارتقا

نسخهٔ جدید را از بخش افزودن افزونه روی همان نصب بارگذاری و جایگزین کنید. برای هر سایت ابزارهای اتصال را دوباره بارگیری کنید. پیش از هر تغییر، از دستیار بخواهید با ابزار هویت، آدرس همان سایت را بخواند. اتصال قبلی و درخواست‌های ذخیره‌شده با ارتقا حفظ می‌شوند. حذف افزونه از پیشخوان برای ارتقا باعث اجرای پاک‌سازی داده‌ها می‌شود.
