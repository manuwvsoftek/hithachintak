<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: sans-serif; font-size: 11px; color: #1a1a2e; }
  h1 { font-size: 16px; margin-bottom: 2px; }
  .meta { font-size: 10px; color: #666; margin-bottom: 14px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #ccc; padding: 5px 8px; text-align: left; }
  th { background: #0f2a4a; color: #fff; }
  td.num, th.num { text-align: right; }
  tr:nth-child(even) td { background: #f5f7fa; }
</style>
</head>
<body>
  <h1>User-wise Enrolment Counts</h1>
  <div class="meta">Generated <?= esc($generatedAt) ?> &middot; <?= number_format(count($rows)) ?> user<?= count($rows) === 1 ? '' : 's' ?></div>
  <table>
    <thead>
      <tr>
        <th>User</th>
        <th>Phone</th>
        <th>Role</th>
        <th>Prant</th>
        <th>Jila</th>
        <th>Prakhand</th>
        <th class="num">Enrolment Count</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= esc($r['name']) ?></td>
          <td><?= esc($r['phone']) ?></td>
          <td><?= esc($r['role']) ?></td>
          <td><?= esc($r['prant']) ?></td>
          <td><?= esc($r['jila']) ?></td>
          <td><?= esc($r['prakhand']) ?></td>
          <td class="num"><?= number_format($r['count']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</body>
</html>
