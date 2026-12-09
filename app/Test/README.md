# หน้าทดลอง (app/Test)

หน้าที่ยังลองอยู่ ยังไม่ขึ้น server ใส่ไว้ที่นี่ที่เดียว แต่ละหน้าอยู่ในโฟลเดอร์ของตัวเอง (controller, service, view รวมกัน)

- เปิดได้เฉพาะเครื่องที่ `APP_ENV=local` (เครื่องพัฒนา) ยกเว้นหน้าที่อยู่ใน `ON_SERVER` ของ `TestServiceProvider` ซึ่งเปิดบน server ด้วย (ตอนนี้: สรุปรายปี ขึ้นทดสอบบน server ตั้งแต่ 8/12/2569 แสดงแค่แท็บยอดขายกับการ์ดรายเดือน)
- ลงทะเบียนผ่าน `TestServiceProvider` ซึ่ง `bootstrap/providers.php` โหลดเฉพาะตอนที่โฟลเดอร์นี้มีอยู่
- ไม่ต้อง `npm run build`: CSS และ script ของแต่ละหน้าอยู่ในไฟล์ view เอง (class ขึ้นต้นด้วย `ys-` เพื่อไม่ชนกับของระบบ)
- เทสต์อยู่ที่ `tests/Feature/TestPages/`

## หน้าที่มี

| หน้า | URL | โฟลเดอร์ |
|---|---|---|
| สรุปรายปี (การ์ดรายเดือน / ตาราง / ปฏิทิน) | `/test/year-summary?year=2026` | `YearSummary/` |

## ตอนจะย้ายเข้าระบบจริง (สรุปรายปี)

1. `YearSummary/YearSummary.php` → `app/Services/YearSummary.php` (เปลี่ยน namespace เป็น `App\Services`)
2. `YearSummaryController` → method ใน `DailyWorkController` หรือ controller ใหม่ใน `app/Http/Controllers`
3. route → `routes/web.php` ในกลุ่ม `perm:page.today` (เช่น `reports/projects/year`) และเพิ่มปุ่ม "เดือน | ปี" ในหน้า `reports/projects`
4. view → `resources/views/reports/` เปลี่ยน CSS ในไฟล์เป็น class ของ Tailwind และ script เป็น Alpine ใน `resources/js/`
5. ย้ายเทสต์ไป `tests/Feature/` แล้วลบโฟลเดอร์ใน app/Test ทิ้ง
