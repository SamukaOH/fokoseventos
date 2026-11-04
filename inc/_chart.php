<?php
/* _chart.php — gráfico de barras (receita/despesa) + linha de tendência.
   Uso: fk_chart($finReport);  — $finReport vem de fin_report(). */

function fk_chart(array $f): void {
  $buckets = $f['buckets'];
  ?>
  <div class="fk-chart">
    <div class="fk-chart-legend">
      <span><i style="background:#141414"></i> Receita</span>
      <span><i style="background:#D9D6CF"></i> Despesas</span>
      <span><i class="line"></i> Tendência</span>
      <span class="fk-trend-pill" style="background:<?= $f['trendBg'] ?>;color:<?= $f['trendFg'] ?>"><?= h($f['trendLabel']) ?> · <?= h($f['trendTxt']) ?></span>
    </div>
    <div class="fk-chart-plot">
      <svg class="fk-trend" viewBox="0 0 100 100" preserveAspectRatio="none">
        <polyline points="<?= h($f['trendPts']) ?>" fill="none" stroke="#F2A900" stroke-width="1.4" vector-effect="non-scaling-stroke" stroke-dasharray="3 2"></polyline>
      </svg>
      <?php foreach ($buckets as $b): ?>
        <div class="fk-bar-col" title="<?= h($b['tip']) ?>">
          <div class="fk-bars">
            <span class="fk-bar-rev" style="height:<?= max(0.5,$b['revH']) ?>%"></span>
            <span class="fk-bar-exp" style="height:<?= max(0.5,$b['expH']) ?>%"></span>
          </div>
          <div class="fk-bar-label"><?= h($b['label']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php
}
