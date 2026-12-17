<?php

// ใช้กฎการตรวจข้อมูลชุดเดียวกันทั้งหน้าสร้างและหน้าแก้ไข
function tournamentFields(): array
{
    $name = postText('name');
    $description = postText('description');
    $start = postText('start_date');
    $end = postText('end_date');

    if ($name === '' || mb_strlen($name) > 200 || strlen($description) > 65535) {
        throw new RuntimeException('กรุณากรอกชื่อไม่เกิน 200 ตัวอักษร และย่อรายละเอียดหากยาวเกินไป');
    }
    if (!validDate($start) || !validDate($end) || $end < $start) {
        throw new RuntimeException('กรุณาระบุช่วงวันที่ให้ถูกต้อง');
    }
    return [$name, $description, $start, $end];
}
