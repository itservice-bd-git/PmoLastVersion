# หน้าทดลอง (app/Test)

หน้าที่ยังลองอยู่ ยังไม่ขึ้น server ใส่ไว้ที่นี่ที่เดียว แต่ละหน้าอยู่ในโฟลเดอร์ของตัวเอง (controller, service, view รวมกัน)

- เปิดได้เฉพาะเครื่องที่ `APP_ENV=local` (เครื่องพัฒนา) ยกเว้นหน้าที่อยู่ใน `ON_SERVER` ของ `TestServiceProvider` ซึ่งเปิดบน server ด้วย (ตอนนี้ไม่มี)
- ลงทะเบียนผ่าน `TestServiceProvider` ซึ่ง `bootstrap/providers.php` โหลดเฉพาะตอนที่โฟลเดอร์นี้มีอยู่
- ไม่ต้อง `npm run build`: CSS และ script ของแต่ละหน้าอยู่ในไฟล์ view เอง (class ขึ้นต้นด้วย `ys-` เพื่อไม่ชนกับของระบบ)
- เทสต์อยู่ที่ `tests/Feature/TestPages/`

## หน้าที่มี

ยังไม่มี (สรุปรายปี ย้ายเข้าระบบจริงที่ `/reports/year` แล้ว เมื่อ 11/12/2569)

## ตอนจะย้ายเข้าระบบจริง

1. service → `app/Services` (เปลี่ยน namespace เป็น `App\Services`)
2. controller → `app/Http/Controllers`
3. route → `routes/web.php` ในกลุ่มสิทธิ์ที่ตรงกัน และใส่ redirect จาก `/test/...` เดิม
4. view → `resources/views/...` · CSS และ script ในไฟล์ย้ายไป `resources/css` / `resources/js` แล้วเพิ่มใน `vite.config.js`
5. ย้ายเทสต์ไป `tests/Feature/` แล้วลบโฟลเดอร์ของหน้านั้นใน app/Test ทิ้ง
