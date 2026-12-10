<?php
// ตัวอย่างไฟล์ตั้งค่า
// บนเซิร์ฟเวอร์ ไฟล์ config.php จริงถูกสร้างอัตโนมัติตอน deploy ครั้งแรก จาก /home/tor/.my.cnf
// และจะไม่ถูกเขียนทับในการ deploy ครั้งต่อไป
return [
    'db_host'        => 'localhost',
    'db_name'        => 'circles',
    'db_user'        => 'circles',
    'db_pass'        => 'CHANGE_ME',
    'allow_register' => true,   // false = ปิดรับสมัคร ให้แอดมินสร้างบัญชีแทน
];
