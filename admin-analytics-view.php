<?php
if (!isset($analytics)) {
    http_response_code(404);
    exit;
}

$summary = $analytics['summary'];
$months = $analytics['months'];
$demand = $analytics['demand'];
$queues = $analytics['queues'];
$queueTotals = $analytics['queue_totals'];
$outcomes = $analytics['outcomes'];
$lastFullMonth = $months[4];
$priorFullMonth = $months[3];
$submissionChange = $lastFullMonth['submitted'] - $priorFullMonth['submitted'];
$demandLeaders = $demand ? array_column(array_filter($demand,
    static fn ($row) => (int) $row['applications'] === (int) $demand[0]['applications']), 'label') : [];
$chartData = [
    'statusLabels' => array_column($analytics['availability'], 'label'),
    'statusValues' => array_map('intval', array_column($analytics['availability'], 'total')),
    'typeLabels' => array_column($analytics['types'], 'label'),
    'typeValues' => array_map('intval', array_column($analytics['types'], 'total')),
    'outcomeLabels' => array_keys($outcomes),
    'outcomeCounts' => array_values($outcomes),
    'monthlyLabels' => array_column($months, 'label'),
    'monthlyValues' => array_column($months, 'submitted'),
    'monthlyCompletions' => array_column($months, 'completed'),
    'demandLabels' => array_column($demand, 'label'),
    'demandApplications' => array_map('intval', array_column($demand, 'applications')),
    'demandCompletions' => array_map('intval', array_column($demand, 'completed')),
];
?>
<section class="analysis-section" id="analysis" aria-labelledby="analytics-title">
    <header class="admin-view-header">
        <h1 id="analytics-title">Data Analytics</h1>
        <a class="btn-add" href="admin.php?export=applications">Download Applications</a>
    </header>

    <dl class="analytics-summary" aria-label="Application overview, all time">
        <?php foreach ([
            'Applications' => [number_format($summary['total']), 'All recorded applications'],
            'Open applications' => [number_format($summary['open']), 'Pending, in review, or approved'],
            'Completed adoptions' => [number_format($summary['completed']), 'Marked completed by staff'],
            'Completed share' => [$summary['completion_share'], 'Completed out of closed applications'],
            'Applicants in queues' => [number_format((int) $queueTotals['applicants']), 'Across ' . number_format((int) $queueTotals['pets']) . ' pets'],
        ] as $label => [$value, $scope]): ?>
            <div><dt><?= e($label) ?></dt><dd><?= e($value) ?><small><?= e($scope) ?></small></dd></div>
        <?php endforeach; ?>
    </dl>

    <section class="analytics-insights" aria-labelledby="analytics-insights-title">
        <h2 id="analytics-insights-title">What the data shows</h2>
        <dl>
            <div><dt>Application activity</dt><dd>
                <?php if ($lastFullMonth['submitted'] || $priorFullMonth['submitted']): ?>
                    <?= e($lastFullMonth['label']) ?> had <strong><?= number_format($lastFullMonth['submitted']) ?></strong> applications, compared with <strong><?= number_format($priorFullMonth['submitted']) ?></strong> in <?= e($priorFullMonth['label']) ?>.
                    <?= $submissionChange === 0 ? 'No change between these two months.' : number_format(abs($submissionChange)) . ($submissionChange > 0 ? ' more.' : ' fewer.') ?>
                <?php else: ?>No applications were recorded in the two most recent full months.<?php endif; ?>
            </dd></div>
            <div><dt>Demand by pet type</dt><dd>
                <?php if ($demandLeaders): ?>
                    <strong><?= e(implode(', ', $demandLeaders)) ?></strong> <?= count($demandLeaders) === 1 ? 'had the most applications' : 'tied for most applications' ?>: <?= number_format((int) $demand[0]['applications']) ?> <?= count($demandLeaders) === 1 ? 'in total' : 'each' ?>. Application counts can also reflect how many pets of each type were listed.
                <?php else: ?>There are no applications to compare by pet type yet.<?php endif; ?>
            </dd></div>
            <div><dt>Closed applications</dt><dd>
                <?php if ($summary['closed']): ?>
                    <strong><?= number_format($summary['completed']) ?> of <?= number_format($summary['closed']) ?></strong> closed applications resulted in a completed adoption. Rejected and withdrawn applications count as closed; approvals do not.
                <?php else: ?>No applications have closed yet, so there is no completed share to report.<?php endif; ?>
            </dd></div>
        </dl>
    </section>

    <section class="analytics-group" aria-labelledby="analytics-trends-title">
        <h2 id="analytics-trends-title">Adoption trends</h2>
        <div class="analysis-grid analytics-chart-grid">
            <article class="analysis-card wide-analysis">
                <h3>Monthly applications and completions</h3>
                <p class="analytics-note">Last six calendar months. The current month is partial. Completions are counted when recorded in status history and may come from earlier applications.</p>
                <div class="analytics-chart analytics-chart-wide"><canvas id="monthlyApplicationsChart" role="img" aria-label="Applications and documented completions per month; values are in the data table below"></canvas></div>
                <details class="analytics-data"><summary>Monthly counts</summary>
                    <table class="mini-table"><thead><tr><th scope="col">Month</th><th scope="col">Submitted</th><th scope="col">Completed</th></tr></thead><tbody>
                    <?php foreach ($months as $month): ?><tr><th scope="row"><?= e($month['label']) ?></th><td><?= $month['submitted'] ?></td><td><?= $month['completed'] ?></td></tr><?php endforeach; ?>
                    </tbody></table>
                </details>
            </article>
            <article class="analysis-card">
                <h3>Applications by current status</h3>
                <div class="analytics-chart"><canvas id="applicationOutcomesChart" role="img" aria-label="Application status counts; values are in the data table below"></canvas></div>
                <details class="analytics-data"><summary>Status counts</summary>
                    <?php foreach ($outcomes as $label => $count): ?><div class="metric-row"><span><?= e($label) ?></span><strong><?= number_format($count) ?></strong></div><?php endforeach; ?>
                </details>
            </article>
            <article class="analysis-card">
                <h3>Demand by pet type</h3>
                <p class="analytics-note">All recorded applications and completed adoptions by pet type. A pet can receive multiple applications.</p>
                <?php if ($demand): ?>
                    <div class="analytics-chart"><canvas id="demandChart" role="img" aria-label="Applications and completed adoptions by pet type; values are in the data table below"></canvas></div>
                    <details class="analytics-data"><summary>Counts by pet type</summary>
                        <table class="mini-table"><thead><tr><th scope="col">Type</th><th scope="col">Applications</th><th scope="col">Completed</th></tr></thead><tbody>
                        <?php foreach ($demand as $row): ?><tr><th scope="row"><?= e($row['label']) ?></th><td><?= number_format((int) $row['applications']) ?></td><td><?= number_format((int) $row['completed']) ?></td></tr><?php endforeach; ?>
                        </tbody></table>
                    </details>
                <?php else: ?><p class="analytics-empty">No applications yet.</p><?php endif; ?>
            </article>
        </div>
    </section>

    <section class="analytics-group" aria-labelledby="analytics-queues-title">
        <header class="admin-view-header">
            <h2 id="analytics-queues-title">Busiest adoption queues</h2>
            <a href="<?= e(adminListUrl([], 'requests')) ?>">View Adoption Requests</a>
        </header>
        <p class="analytics-note">Up to five pets with the most pending or under-review applications. Ties are sorted by the oldest application. Approved adopters are not counted in the queue.</p>
        <?php if ($queues): ?>
            <div class="admin-table-scroll analytics-queue-table" tabindex="0" role="region" aria-label="Busiest adoption queues">
                <table><thead><tr><th scope="col">Pet</th><th scope="col">Pet status</th><th scope="col">In queue</th><th scope="col">Oldest application</th></tr></thead><tbody>
                    <?php foreach ($queues as $row): ?><tr>
                        <th scope="row"><?= e($row['name']) ?><small><?= e($row['type']) ?></small></th>
                        <td><?= e($row['status'] === 'Reserved' ? 'Reserved' : 'Accepting applications') ?></td>
                        <td><?= number_format((int) $row['queued']) ?></td>
                        <td><?= e(substr($row['oldest'], 0, 10)) ?></td>
                    </tr><?php endforeach; ?>
                </tbody></table>
            </div>
        <?php else: ?><p class="analytics-empty">No pets have applicants waiting.</p><?php endif; ?>
    </section>

    <section class="analytics-group" aria-labelledby="analytics-inventory-title">
        <h2 id="analytics-inventory-title">Pet inventory</h2>
        <div class="analysis-grid analytics-chart-grid">
            <?php foreach ([['Pet availability', 'availabilityChart', $analytics['availability']], ['Pets by type', 'petTypeChart', $analytics['types']]] as [$heading, $chartId, $rows]): ?>
                <article class="analysis-card">
                    <h3><?= e($heading) ?></h3>
                    <?php if ($rows): ?>
                        <div class="analytics-chart"><canvas id="<?= e($chartId) ?>" role="img" aria-label="<?= e($heading) ?>; values are in the data table below"></canvas></div>
                        <details class="analytics-data"><summary>View counts</summary>
                            <?php foreach ($rows as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= number_format((int) $row['total']) ?></strong></div><?php endforeach; ?>
                        </details>
                    <?php else: ?><p class="analytics-empty">No pets recorded.</p><?php endif; ?>
                </article>
            <?php endforeach; ?>
            <article class="analysis-card wide-analysis">
                <h3>Pets by gender</h3>
                <?php if (!$analytics['gender']): ?><p class="analytics-empty">No pets recorded.</p><?php endif; ?>
                <?php foreach ($analytics['gender'] as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= number_format((int) $row['total']) ?></strong></div><?php endforeach; ?>
            </article>
        </div>
    </section>
</section>
<script id="admin-chart-data" type="application/json"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
