<?php

// แต่ละบทบาทเห็นทัวร์นาเมนต์จากแหล่งการมอบหมายของตน
function tournamentScope(string $role): string
{
    switch ($role) {
        case 'OPERATION_ADMIN':
            return 't.created_by = ?';
        case 'SPORT_MANAGER':
            return 'EXISTS (SELECT 1 FROM tournament_sports ts
                JOIN sport_staff_assignments a ON a.tournament_sport_id = ts.id
                WHERE ts.tournament_id = t.id AND a.user_id = ?)';
        case 'MATCH_OFFICIAL':
            return 'EXISTS (SELECT 1 FROM tournament_sports ts
                JOIN competition_stages cs ON cs.tournament_sport_id = ts.id
                JOIN matches m ON m.stage_id = cs.id
                WHERE ts.tournament_id = t.id AND m.official_id = ?)';
        case 'PUBLIC_RELATIONS':
            return 'EXISTS (SELECT 1 FROM tournament_staff st WHERE st.tournament_id = t.id AND st.user_id = ?)';
        default:
            stopRequest(403, 'ไม่มีสิทธิ์เข้าถึงทัวร์นาเมนต์');
    }
}

function selectedTournament(PDO $pdo): array
{
    // อ่านรหัสจาก URL เพื่อให้แต่ละแท็บเปิดทัวร์นาเมนต์คนละรายการได้
    if (!isset($_GET['tournament'])) {
        redirect('/sport_v4/select-tournament.php');
    }
    $id = requestId($_GET['tournament']);
    $scope = tournamentScope($_SESSION['role']);
    $tournament = query($pdo, "SELECT t.* FROM tournaments t
        WHERE t.id = ? AND t.deleted_at IS NULL AND ($scope)",
        [$id, $_SESSION['user_id']])->fetch();
    if (!$tournament) {
        stopRequest(404, 'ไม่พบทัวร์นาเมนต์ หรือไม่มีสิทธิ์เข้าถึง');
    }
    return $tournament;
}

function tournamentStatusLabel(string $status): string
{
    return [
        'DRAFT' => 'ฉบับร่าง',
        'ACTIVE' => 'เผยแพร่แล้ว',
        'COMPLETED' => 'สิ้นสุดแล้ว',
    ][$status] ?? $status;
}

function tournamentDates(array $tournament): string
{
    $start = $tournament['start_date'];
    $end = $tournament['end_date'];
    if ($start && $end && $start !== $end) {
        return $start . ' ถึง ' . $end;
    }
    return $start ?: ($end ?: 'ยังไม่กำหนดวันแข่งขัน');
}
