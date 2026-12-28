<?php $this->layout_file = APP_ROOT . '/view/_layout/texas.php'; ?>
<h1>Checks</h1><p class="lede">Every sale and every stopped sale. Texas asks shops to keep records for three years.</p>
<a class="btn-go" href="/texas/checks?csv=1">Download all as a spreadsheet</a>
<div class="scroll"><table><tr><th>When</th><th>Result</th><th>Lots or reason</th><th>Cashier</th><th class="n">Total</th></tr>
<?php foreach ($data['list'] as $r) { printf('<tr class="%s"><td>%s</td><td><b>%s</b></td><td>%s</td><td>%s</td><td class="n">%s</td></tr>', $r['sale'] ? 'ok' : 'no', __h($r['at']), $r['sale'] ? 'Sold' : 'Stopped', __h($r['sale'] ? $r['lots'] : $r['why']), __h($r['cashier']), $r['sale'] ? '$' . number_format($r['total'], 2) : ''); } ?>
</table></div>
