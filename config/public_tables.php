<?php

function publicMatches(array $matches, bool $results = false): void
{
    if (!$matches) {
        echo '<p class="text-slate-600">' . ($results ? 'ยังไม่มีผลการแข่งขันที่อนุมัติ' : 'ยังไม่มีตารางที่เผยแพร่') . '</p>';
        return;
    }
    ?>
    <div class="data-scroll">
        <table class="data-table bg-white align-middle">
            <thead><tr><th>ทัวร์นาเมนต์ / กีฬา</th><th>รอบ</th><th><?= $results ? 'ผลการแข่งขัน' : 'คู่แข่งขัน' ?></th><th>วันและเวลา</th><th>สนาม</th></tr></thead>
            <tbody>
            <?php foreach ($matches as $match): ?>
                <tr>
                    <td><a href="/sport_v4/tournament.php?id=<?= (int) $match['tournament_id'] ?>"><?= e($match['tournament_name']) ?></a><br><?= e($match['sport_name']) ?></td>
                    <td><?= e($match['stage_name']) ?></td>
                    <td><?= e($results ? scoreLabel($match) : matchLabel($match)) ?></td>
                    <td class="whitespace-nowrap"><?= e($match['match_date'] . ' ' . substr($match['match_time'], 0, 5)) ?></td>
                    <td><?= e($match['venue'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}
