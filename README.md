# คู่มือแก้ไข Sport V4

โปรเจกต์อยู่ที่ `C:\xampp\htdocs\sport_v4` ใช้ PHP บน XAMPP เชื่อม MariaDB ฐาน `sportv4` ผ่าน PDO และใช้ Tailwind CSS กับฟอนต์ Prompt

- [หน้าแรกสาธารณะ](http://localhost/sport_v4/)
- [หน้าเข้าสู่ระบบทีมงาน](http://localhost/sport_v4/login.php)
- [หน้าเลือกทัวร์นาเมนต์](http://localhost/sport_v4/select-tournament.php)

## บัญชีสำหรับทดสอบบน localhost

เปิด [หน้าเข้าสู่ระบบทีมงาน](http://localhost/sport_v4/login.php) แล้วใช้บัญชีตามบทบาท

| บทบาท | อีเมล |
| --- | --- |
| System Admin · ผู้ดูแลระบบ | `admin@sport.local` |
| Operation Admin · ผู้จัดการทัวร์นาเมนต์ | `operation@sport.local` |
| Sport Manager · ผู้จัดการกีฬา | `manager@sport.local` |
| Match Official · เจ้าหน้าที่บันทึกผล | `official@sport.local` |
| Public Relations · เจ้าหน้าที่ประชาสัมพันธ์ | `pr@sport.local` |

ใช้รหัสผ่านที่กำหนดตอนสร้างบัญชี สำหรับเครื่องเดโมเดิม ให้ดูไฟล์ `DEMO-LOCAL.md` ในโฟลเดอร์โปรเจกต์

System Admin เข้าแดชบอร์ดส่วนกลางเพื่อจัดการบัญชีและชนิดกีฬา ส่วนอีกสี่บทบาทให้เลือกการ์ด **Sport V4 Demo - ทดสอบทีมงาน** ซึ่งเตรียมกีฬา ทีม และแมตช์ที่มอบหมายไว้แล้ว ทัวร์นาเมนต์นี้เริ่มในสถานะฉบับร่างสำหรับทดสอบบนเครื่อง

- Operation Admin เปิดหน้าจัดการทัวร์นาเมนต์ แล้วกดเผยแพร่เมื่อต้องการทดลองให้คนทั่วไปดู
- Sport Manager เปิดกีฬาที่ได้รับมอบหมาย และเปิดหน้าตรวจผลหลังเจ้าหน้าที่ส่งคะแนน
- Match Official เปิดแมตช์ที่ได้รับมอบหมาย แล้วกรอกคะแนนหรือบันทึกร่าง
- Public Relations เปิดหน้าจัดการข่าวและทดลองสร้างข่าวทั่วไป เมื่อผลได้รับอนุมัติแล้วจะเลือกผลมาใช้ประกอบข่าวได้

ถ้าติดตั้งบนฐานข้อมูลที่มีบทบาทแล้วและยังไม่มีบัญชีเดโม ให้ตั้งตัวแปรสภาพแวดล้อม `SPORT_DEMO_PASSWORD` เป็นรหัสผ่านสำหรับเครื่องทดสอบ แล้วรัน `C:\xampp\php\php.exe database/seed.php` จากโฟลเดอร์โปรเจกต์ สคริปต์จะสร้างเฉพาะบัญชีที่ยังไม่มีและเก็บรหัสผ่านแบบแฮช

## ถ้าจะแก้ ให้เริ่มที่ไฟล์นี้

| สิ่งที่จะเปลี่ยน | ไฟล์ที่ควรเปิด |
| --- | --- |
| ชื่อเว็บ โลโก้ เมนูด้านบน และปุ่มกลับแดชบอร์ด | [config/layout.php](config/layout.php) และ [assets/images/rmutt-logo.png](assets/images/rmutt-logo.png) |
| โทนสีน้ำเงิน–ขาว ปุ่ม ฟอร์ม การ์ด ระยะขอบ และตาราง | [assets/css/sport.css](assets/css/sport.css) |
| ฟอนต์ Prompt หรือไฟล์ฟอนต์ที่โหลด | [assets/css/prompt.css](assets/css/prompt.css) และ [assets/fonts/](assets/fonts/) |
| หน้าแรกและจำนวนรายการล่าสุดที่แสดง | [index.php](index.php) |
| หน้าทัวร์นาเมนต์สาธารณะ รายชื่อกีฬา ทีม ตาราง และผล | [tournament.php](tournament.php) และ [config/public_tables.php](config/public_tables.php) สำหรับหน้าตาตารางที่ใช้ร่วมกัน |
| รายการข่าวและรายละเอียดข่าวสาธารณะ | [news.php](news.php) และฟังก์ชัน `newsCards()` ใน [config/news.php](config/news.php) |
| ฟอร์มเข้าสู่ระบบและหน้าที่เปิดหลังล็อกอิน | [login.php](login.php) ส่วนการออกจากระบบอยู่ที่ [logout.php](logout.php) |
| การ์ดเลือกทัวร์นาเมนต์ ข้อมูลย่อ ปุ่มสร้าง และรายการกู้คืน | [select-tournament.php](select-tournament.php) |
| เมนูและรายละเอียดในแดชบอร์ดของแต่ละบทบาท | [dashboard.php](dashboard.php) |
| สร้างหรือกู้คืนทัวร์นาเมนต์ | [operation/tournaments.php](operation/tournaments.php) |
| แก้ไข ลบ เผยแพร่ทัวร์นาเมนต์ เพิ่มกีฬา และมอบหมายทีมงาน | [operation/manage.php](operation/manage.php) ส่วนกฎตรวจชื่อและช่วงวันที่อยู่ที่ [operation/tournament_fields.php](operation/tournament_fields.php) |
| เพิ่มบัญชี กำหนดบทบาทตอนสร้าง และเปิดหรือปิดบัญชี | [admin/users.php](admin/users.php) |
| ชนิดกีฬา รูปแบบคะแนน และจำนวนเซตสูงสุด | [admin/sports.php](admin/sports.php) |
| กีฬาที่ผู้จัดการกีฬาได้รับมอบหมาย | [manager/sports.php](manager/sports.php) |
| ทีม รอบแข่งขัน คู่แข่งขัน เวลา สนาม การเปิดตาราง และเจ้าหน้าที่ | [manager/manage.php](manager/manage.php) |
| รายการแมตช์ของเจ้าหน้าที่และฟอร์มคะแนน | [official/matches.php](official/matches.php) และ [official/result.php](official/result.php) |
| การอนุมัติผล ส่งกลับแก้ไข และเหตุผลที่ส่งกลับ | [manager/review.php](manager/review.php) |
| รายการข่าวสำหรับทีมประชาสัมพันธ์ ฟอร์มข่าว และการเลือกผลประกอบ | [pr/posts.php](pr/posts.php) และ [pr/edit.php](pr/edit.php) |
| ชนิดและขนาดไฟล์ภาพปก หรือสิทธิ์ในการเปิดภาพ | ฟังก์ชัน `saveCover()` ใน [config/news.php](config/news.php), [cover.php](cover.php) และ [database/covers/.htaccess](database/covers/.htaccess) |
| การเชื่อมต่อฐานข้อมูล เซสชัน การตรวจบทบาท CSRF และการแสดงข้อความอย่างปลอดภัย | [config/bootstrap.php](config/bootstrap.php) |
| สิทธิ์เห็นทัวร์นาเมนต์ของแต่ละบทบาท และตัวกรองสถานะที่ใช้ในหน้าสาธารณะ | [config/tournament_access.php](config/tournament_access.php) และ [config/matches.php](config/matches.php) |

## จุดที่ควรดูคู่กันเมื่อแก้โค้ด

### เปลี่ยนการเข้าถึงของทีมงาน

ทีมงานประจำการแข่งขันเข้า `login.php` แล้วเลือกการ์ดที่ `select-tournament.php` จากนั้นไปที่ `dashboard.php?tournament=ID` ส่วน System Admin เข้าแดชบอร์ดงานส่วนกลางโดยตรง หน้าเว็บสาธารณะใช้เมนูจาก `config/layout.php` โดยไม่มีปุ่มเข้าสู่ระบบ

`requireRole()` ใน `config/bootstrap.php` ตรวจประเภทบัญชี และ `selectedTournament()` ใน `config/tournament_access.php` ตรวจสิทธิ์ต่อทัวร์นาเมนต์จาก URL หน้าจัดการรายกีฬาหรือรายแมตช์ตรวจสิทธิ์ของรายการนั้นใน PHP ก่อนเขียนข้อมูลด้วย เมื่อเพิ่มปุ่มหรือฟอร์ม ให้ตรวจ handler ฝั่ง PHP และส่ง `csrf_token` สำหรับคำขอที่เปลี่ยนข้อมูล

### เปลี่ยนกติกาเผยแพร่และบันทึกผล

- ผู้จัดการกีฬาเปิดตารางใน `manager/manage.php` แล้ว Operation Admin เผยแพร่ทัวร์นาเมนต์ใน `operation/manage.php` กฎที่หน้าสาธารณะใช้ร่วมกันอยู่ที่ `PUBLIC_TOURNAMENT` และ `PUBLIC_SPORT` ใน `config/matches.php`
- ผลเริ่มเป็น `DRAFT` เจ้าหน้าที่ส่งเป็น `PENDING` ที่ `official/result.php` ผู้จัดการกีฬาอนุมัติเป็น `APPROVED` หรือส่งกลับเป็น `DRAFT` พร้อมเหตุผลที่ `manager/review.php` ผลที่อนุมัติแสดงได้ทันทีโดยมีเงื่อนไขว่าทัวร์นาเมนต์กับตารางเผยแพร่แล้ว
- ผลใช้ `match_results` เก็บสถานะและผู้ตรวจ ส่วน `result_details` เก็บคะแนน `SCORE` คือคะแนนรวม และ `SET` คือจำนวนเซตที่แต่ละทีมชนะ หากแก้กติกาคะแนน ให้ตรวจทั้งค่าที่ตั้งใน `admin/sports.php` และค่าที่ตรวจตอนบันทึกใน `official/result.php`
- ข่าวใช้ `pr_posts` และเลือกผูกกับผลที่อนุมัติในทัวร์นาเมนต์เดียวกันได้ การลบทัวร์นาเมนต์เติม `deleted_at` เพื่อซ่อนรายการและข้อมูลที่เกี่ยวข้อง การกู้คืนล้างค่านี้และใช้สถานะเผยแพร่เดิม

### เปลี่ยนหน้าตาด้วย Tailwind CSS

แก้คลาสในไฟล์ PHP ของหน้านั้น หรือแก้ส่วนที่ใช้ร่วมกันใน `assets/css/sport.css` แล้วสร้าง `assets/css/sport.min.css` ใหม่ ไฟล์ `sport.min.css` คือไฟล์ที่หน้าเว็บโหลดจริง

เปิด PowerShell ที่โฟลเดอร์โปรเจกต์ หากยังไม่มี `node_modules` ให้รัน `npm.cmd ci` หนึ่งครั้ง จากนั้นรันคำสั่งนี้หลังแก้ CSS หรือเพิ่มคลาส Tailwind ใน PHP

```powershell
npm.cmd run build:css
```

### ตรวจหลังแก้

1. ตรวจไวยากรณ์ไฟล์ PHP ที่แก้ เช่น `C:\xampp\php\php.exe -l operation/manage.php`
2. เปิดหน้าที่แก้ใน XAMPP และใช้บัญชีบทบาทที่เกี่ยวข้องลองกดปุ่มหรือส่งฟอร์มจริง
3. ถ้าแก้สิทธิ์หรือการเผยแพร่ ให้ลองเปิด URL เดียวกันด้วยบัญชีที่ไม่มีสิทธิ์และหน้าต่างส่วนตัว
4. ถ้าติดตั้งบนฐาน `sportv4` ที่ยังไม่มีคอลัมน์ `deleted_at` ให้นำเข้า [database/001_tournament_soft_delete.sql](database/001_tournament_soft_delete.sql) ผ่าน phpMyAdmin
