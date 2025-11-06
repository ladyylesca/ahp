<?php
// process.php
// menerima POST dari index.php dan menghitung AHP

function err($m){
  echo '<p style="color:#900;font-weight:bold;">Error: '.htmlspecialchars($m).'</p>';
  echo '<p><a href="index.php">&larr; Kembali</a></p>';
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: index.php'); exit;
}

$nC = intval($_POST['nCriteria'] ?? 0);
$nA = intval($_POST['nAlternatives'] ?? 0);
if ($nC <= 0 || $nA <= 0) err('Jumlah kriteria atau alternatif tidak valid.');

$criteria = explode('||', $_POST['criteriaNamesRaw'] ?? '');
$alts = explode('||', $_POST['altNamesRaw'] ?? '');
if (count($criteria) < $nC) {
  // pad
  for ($i=count($criteria); $i<$nC; $i++) $criteria[] = 'K'.($i+1);
}
if (count($alts) < $nA) {
  for ($i=count($alts); $i<$nA; $i++) $alts[] = 'A'.($i+1);
}

// Helper to read matrix posted fields prefix_cell_i_j
function read_matrix($prefix, $n) {
  $M = array();
  for ($i=0;$i<$n;$i++){
    $row = array();
    for ($j=0;$j<$n;$j++){
      $key = $prefix . '_cell_' . $i . '_' . $j;
      if (!isset($_POST[$key])) {
        err("Matrix '$prefix' tidak lengkap. Missing $key");
      }
      $v = trim($_POST[$key]);
      if ($v === '') err("Nilai kosong pada $key");
      if (!is_numeric($v)) err("Nilai non-numerik pada $key: $v");
      $row[] = floatval($v);
    }
    $M[] = $row;
  }
  return $M;
}

// read criteria matrix
$A_crit = read_matrix('criteria', $nC);

// read alt matrices per criterion
$A_alts = array();
for ($ci=0;$ci<$nC;$ci++){
  $prefix = 'alt_for_' . $ci;
  $A_alts[$ci] = read_matrix($prefix, $nA);
}

// AHP math functions
function mat_vec_mul($A, $v){
  $n = count($A);
  $r = array_fill(0,$n,0.0);
  for ($i=0;$i<$n;$i++){
    for ($j=0;$j<$n;$j++){
      $r[$i] += $A[$i][$j] * $v[$j];
    }
  }
  return $r;
}
function vec_sum($v){ $s=0; foreach($v as $x) $s+=$x; return $s; }
function vec_div_scalar($v,$s){ if ($s==0) return $v; $r=[]; foreach($v as $x) $r[] = $x/$s; return $r; }

function power_method($A, $maxIter=200, $tol=1e-9){
  $n = count($A);
  // validate square
  foreach($A as $row) if (count($row) !== $n) throw new Exception('Matrix tidak persegi.');
  $v = array_fill(0,$n,1.0);
  $v = vec_div_scalar($v, array_sum($v));
  for ($it=0;$it<$maxIter;$it++){
    $Av = mat_vec_mul($A, $v);
    $sumAv = vec_sum($Av);
    if ($sumAv == 0) break;
    $vNext = vec_div_scalar($Av, $sumAv);
    // check convergence (L1)
    $diff=0;
    for ($i=0;$i<$n;$i++) $diff += abs($vNext[$i] - $v[$i]);
    $v = $vNext;
    if ($diff < $tol) break;
  }
  // estimate lambda_max
  $Av = mat_vec_mul($A, $v);
  $ratios = array();
  for ($i=0;$i<$n;$i++){
    if ($v[$i] == 0) $ratios[] = 0; else $ratios[] = $Av[$i] / $v[$i];
  }
  $lambda = array_sum($ratios) / $n;
  return array('w' => $v, 'lambda' => $lambda);
}

// RI table (Saaty)
$RI = array(
  1 => 0.00, 2 => 0.00, 3 => 0.58, 4 => 0.90, 5 => 1.12,
  6 => 1.24, 7 => 1.32, 8 => 1.41, 9 => 1.45, 10 => 1.49
);

try {
  $critResult = power_method($A_crit);
  $critW = $critResult['w'];
  $lambdaC = $critResult['lambda'];
  $CIc = ($lambdaC - $nC)/($nC-1);
  $RIc = isset($RI[$nC]) ? $RI[$nC] : 1.49;
  $CRc = ($RIc == 0) ? 0 : $CIc / $RIc;

  $altWeightsByCrit = array();
  for ($ci=0;$ci<$nC;$ci++){
    $res = power_method($A_alts[$ci]);
    $altWeightsByCrit[$ci] = $res;
    $lambdaA = $res['lambda'];
    $CIa = ($lambdaA - $nA)/($nA-1);
    $RIa = isset($RI[$nA]) ? $RI[$nA] : 1.49;
    $CRa = ($RIa == 0) ? 0 : $CIa / $RIa;
    // store
    $altWeightsByCrit[$ci]['CI'] = $CIa;
    $altWeightsByCrit[$ci]['RI'] = $RIa;
    $altWeightsByCrit[$ci]['CR'] = $CRa;
  }

  // aggregate global scores
  $global = array_fill(0,$nA,0.0);
  for ($ci=0;$ci<$nC;$ci++){
    $wC = $critW[$ci];
    $wAlts = $altWeightsByCrit[$ci]['w'];
    for ($ai=0;$ai<$nA;$ai++){
      $global[$ai] += $wC * $wAlts[$ai];
    }
  }

} catch (Exception $e){
  err('Kesalahan perhitungan: ' . $e->getMessage());
}

?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Hasil AHP</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="container">
    <h1>Hasil Perhitungan AHP</h1>

    <section class="card">
      <h2>Bobot Kriteria</h2>
      <table class="result">
        <thead><tr><th>Kriteria</th><th>Bobot (w)</th></tr></thead>
        <tbody>
          <?php
          for ($i=0;$i<$nC;$i++){
            echo '<tr><td>'.htmlspecialchars($criteria[$i]).'</td><td>'.number_format($critW[$i],6).'</td></tr>';
          }
          ?>
        </tbody>
      </table>
      <div class="muted">
        Lambda max: <?= number_format($lambdaC,6) ?> |
        CI: <?= number_format($CIc,6) ?> |
        RI: <?= number_format($RIc,6) ?> |
        <strong>CR: <?= number_format($CRc,6) ?></strong>
        <?php if ($CRc > 0.1) echo '<span style="color:#900;font-weight:bold;"> — Tidak konsisten (CR > 0.1)</span>'; ?>
      </div>
    </section>

    <section class="card">
      <h2>Bobot Alternatif per Kriteria</h2>
      <?php
      for ($ci=0;$ci<$nC;$ci++){
        echo '<div class="subcard"><h3>'.htmlspecialchars($criteria[$ci]).'</h3>';
        echo '<table class="result small"><thead><tr><th>Alternatif</th><th>Bobot</th></tr></thead><tbody>';
        $wAlts = $altWeightsByCrit[$ci]['w'];
        for ($ai=0;$ai<$nA;$ai++){
          echo '<tr><td>'.htmlspecialchars($alts[$ai]).'</td><td>'.number_format($wAlts[$ai],6).'</td></tr>';
        }
        echo '</tbody></table>';
        echo '<div class="muted">Lambda: '.number_format($altWeightsByCrit[$ci]['lambda'],6).' | CI: '.number_format($altWeightsByCrit[$ci]['CI'],6).' | RI: '.number_format($altWeightsByCrit[$ci]['RI'],6).' | <strong>CR: '.number_format($altWeightsByCrit[$ci]['CR'],6).'</strong>';
        if ($altWeightsByCrit[$ci]['CR'] > 0.1) echo ' <span style="color:#900;font-weight:bold;">— Tidak konsisten</span>';
        echo '</div></div>';
      }
      ?>
    </section>

    <section class="card">
      <h2>Peringkat Global</h2>
      <?php
      // sort global descending
      $rank = array();
      for ($ai=0;$ai<$nA;$ai++){
        $rank[] = array('name'=>$alts[$ai],'score'=>$global[$ai]);
      }
      usort($rank, function($a,$b){ return ($b['score'] <=> $a['score']); });
      ?>
      <table class="result">
        <thead><tr><th>Peringkat</th><th>Alternatif</th><th>Skor Global</th></tr></thead>
        <tbody>
        <?php
        foreach ($rank as $i => $r){
          echo '<tr><td>'.($i+1).'</td><td>'.htmlspecialchars($r['name']).'</td><td>'.number_format($r['score'],6).'</td></tr>';
        }
        ?>
        </tbody>
      </table>
    </section>

    <div class="actions">
      <a class="btn" href="index.php">Hitung lagi</a>
    </div>

    <footer class="muted">Jika Anda ingin output bisa diekspor (Excel/PDF) atau hasil disimpan ke DB, beri tahu saya nanti.</footer>
  </div>
</body>
</html>
