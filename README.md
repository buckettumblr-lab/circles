# CircleS

แพลตฟอร์มโซเชียลแบบ "วง" (แนวคิด Google+ Circles): แบ่งคนรู้จักเป็นวง แล้วเลือกได้ทุกโพสต์ว่าวงไหนเห็น ใช้งานผ่านเว็บและ PWA

## โครงสร้าง

- `app/` ไฟล์เว็บทั้งหมด ถูกคัดลอกไปที่ `/var/www/html/circles` บนเซิร์ฟเวอร์ 10.0.0.69
- `.github/workflows/deploy.yml` deploy อัตโนมัติเมื่อ merge เข้า `main` ผ่าน self-hosted runner label `circles`

ไฟล์ `config.php` และโฟลเดอร์ `uploads/` บนเซิร์ฟเวอร์จะไม่ถูกเขียนทับหรือลบตอน deploy

## สถานะ

- เข้าสู่ระบบ / สมัครสมาชิก (บัญชีแรกเป็นผู้ดูแลระบบ)
- โปรไฟล์ผู้ใช้ แก้ชื่อ แนะนำตัว รูปโปรไฟล์ รหัสผ่าน
- ข้อความส่วนตัว (ดึงข้อความใหม่ทุก 8 วินาที)
- แจ้งปัญหาการใช้งาน และหลังบ้านแอดมิน: จัดการผู้ใช้ (บทบาท ระงับ รีเซ็ตรหัส) ตอบเรื่องที่แจ้ง บันทึกการทำงาน
- เข้าสู่ระบบ / สมัครด้วย Google (ตั้ง Client ID ในหลังบ้าน › ตั้งค่าระบบ ต้องเปิดผ่านโดเมน ไม่ใช่ IP ภายใน)
- โพสต์จริง: เลือกคนเห็น (สาธารณะ หรือวงที่เลือก) ใส่รูปได้ 4 รูป แท็ก @ชื่อผู้ใช้ ถูกใจ ความเห็น แจ้งเตือน
- วงของฉัน: สร้าง/เปลี่ยนชื่อ/ลบวง ใส่คนเข้าวงจากหน้าค้นหาคน หน้าวง หรือหน้าโปรไฟล์

## ที่อยู่หน้า (page router)

`app/index.php` เป็นตัวเลือกหน้า: `/circles/` ฟีด, `/circles/ชื่อผู้ใช้` โปรไฟล์และโพสต์, `/circles/post/12` โพสต์เดียว,
`/circles/messages`, `/circles/circles`, `/circles/notifications`, `/circles/people`, `/circles/settings`, `/circles/admin` ฯลฯ

ที่อยู่แบบนี้ตั้งในการตั้งค่า Apache ของเครื่อง (ไม่ใช้ `.htaccess`) ไฟล์ `/etc/apache2/conf-available/circles.conf`:

```apache
<Directory /var/www/html/circles>
    FallbackResource /circles/index.php
    <FilesMatch "^(config|config\.sample|lib|lib_posts)\.php$">
        Require all denied
    </FilesMatch>
</Directory>
<Directory /var/www/html/circles/pages>
    Require all denied
</Directory>
<Directory /var/www/html/circles/uploads>
    <FilesMatch "\.(php[0-9]?|phtml|phar)$">
        Require all denied
    </FilesMatch>
</Directory>
```

ระบบตรวจเองอัตโนมัติ ถ้ายังไม่ได้ตั้งจะใช้ลิงก์แบบ `/circles/?p=profile&u=ชื่อผู้ใช้` แทน และใช้งานได้ปกติ

PHP 8.1+ (pdo_mysql, gd ถ้ามีจะย่อรูปโปรไฟล์และรูปในโพสต์ให้) และ MySQL 8

## ฐานข้อมูล

- ฐานข้อมูล `circles` บน 10.0.0.69 ผู้ใช้ `circles@localhost` (รหัสอยู่ใน `/home/tor/.my.cnf` บนเซิร์ฟเวอร์เท่านั้น)
- ไฟล์ใน `db/migrations/` ถูกรันตามลำดับชื่อไฟล์ ไฟล์ละครั้ง ตอน deploy และบันทึกไว้ในตาราง `schema_migrations`
- ห้ามแก้ไฟล์ migration ที่รันไปแล้ว ให้เพิ่มไฟล์ใหม่ เช่น `002_xxx.sql` แทน

## สองเว็บจากโค้ดชุดเดียว

| เว็บ | โฟลเดอร์ | ฐานข้อมูล | หน้าตา | ระดับการมองเห็น |
|---|---|---|---|---|
| `/circles` | /var/www/html/circles | circles | ขาว แถบเมนูลอยด้านบน | 3 ขั้น: เฉพาะฉัน / วงที่เลือก / สาธารณะ |
| `/orbit` | /var/www/html/orbit | orbit | อวกาศมืด 3 คอลัมน์ | 5 ขั้น: Only Me / Black Box / Planet / Galaxy / Space + On Timeline (ปิด = Black Hole หายใน 24 ชม.) |

ค่า `flavor` ใน config.php ของแต่ละโฟลเดอร์บอกว่าเป็นเว็บไหน (ไม่มีค่า = circles) workflow deploy ลงทั้งสองโฟลเดอร์และรัน migration แยกฐานข้อมูล
