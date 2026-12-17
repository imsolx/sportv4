<?php

// JOIN ทีมผ่านรายการเข้าร่วมของกีฬานั้น ส่วนผลอาจยังไม่มีจึงใช้ LEFT JOIN
const MATCH_SELECT = 'SELECT m.*, cs.stage_name, ts.id AS tournament_sport_id,
    ts.status AS sport_status, t.id AS tournament_id, t.name AS tournament_name,
    t.status AS tournament_status, s.name AS sport_name, s.scoring_type, s.max_sets,
    a.name AS team_a_name, b.name AS team_b_name, mr.id AS result_id,
    mr.status AS result_status, mr.review_feedback, mr.submitted_by, mr.submitted_at,
    mr.approved_at, rd.score_a, rd.score_b
    FROM matches m
    JOIN competition_stages cs ON cs.id = m.stage_id
    JOIN tournament_sports ts ON ts.id = cs.tournament_sport_id
    JOIN tournaments t ON t.id = ts.tournament_id AND t.deleted_at IS NULL
    JOIN sports s ON s.id = ts.sport_id
    JOIN team_sport_entries ea ON ea.id = m.team_a_id AND ea.tournament_sport_id = ts.id
    JOIN team_sport_entries eb ON eb.id = m.team_b_id AND eb.tournament_sport_id = ts.id
    JOIN teams a ON a.id = ea.team_id
    JOIN teams b ON b.id = eb.team_id
    LEFT JOIN match_results mr ON mr.match_id = m.id
    LEFT JOIN result_details rd ON rd.result_id = mr.id';

// การเปิดตารางของกีฬาและการเผยแพร่ทัวร์นาเมนต์เป็นคนละสถานะ
const PUBLIC_TOURNAMENT = "t.deleted_at IS NULL AND t.status IN ('ACTIVE', 'COMPLETED')";
const PUBLIC_SPORT = "ts.status IN ('OPEN', 'CLOSED')";
const APPROVED_RESULT = "mr.status = 'APPROVED' AND rd.id IS NOT NULL";

function matchLabel(array $match): string
{
    return $match['team_a_name'] . ' พบ ' . $match['team_b_name'];
}

function scoreLabel(array $match): string
{
    $suffix = $match['scoring_type'] === 'SET' ? ' เซต' : '';
    return $match['team_a_name'] . ' ' . $match['score_a'] . '–' . $match['score_b'] . ' ' . $match['team_b_name'] . $suffix;
}
