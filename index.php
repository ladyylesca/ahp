<?php
// index.php
// Simple AHP input UI — submit ke process.php
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>AHP Web — Input</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="container">
    <h1>AHP — Input Data</h1>

    <section class="card">
      <h2>1. Tentukan jumlah & nama</h2>
      <form id="setupForm" onsubmit="return false;">
        <div class="row">
          <label>Jumlah Kriteria</label>
          <input type="number" id="nCriteria" value="3" min="1" required>
        </div>
        <div class="row">
          <label>Jumlah Alternatif</label>
          <input type="number" id="nAlternatives" value="3" min="1" required>
        </div>

        <div class="row">
          <label>Nama Kriteria (pisah koma) — contoh: Harga, Kualitas, Layanan</label>
          <input type="text" id="criteriaNames" placeholder="K1, K2, K3" value="K1, K2, K3">
        </div>

        <div class="row">
          <label>Nama Alternatif (pisah koma) — contoh: A1, A2, A3</label>
          <input type="text" id="altNames" placeholder="A1, A2, A3" value="A1, A2, A3">
        </div>

        <div class="actions">
          <button id="buildBtn">Buat Matriks Perbandingan</button>
        </div>
      </form>
    </section>

    <form id="ahpForm" method="post" action="process.php">
      <div id="matricesArea"></div>

      <div class="actions" id="submitArea" style="display:none;">
        <button type="submit">Hitung AHP</button>
      </div>
    </form>

    <footer class="muted">Versi sederhana — jika butuh ekspor Excel/PDF atau baca file .xls/.xlsx, saya bisa tambahkan.</footer>
  </div>

<script>
function q(sel){return document.querySelector(sel)}
function qAll(sel){return document.querySelectorAll(sel)}

function parseNames(txt, expected){
  const parts = txt.split(',').map(s=>s.trim()).filter(Boolean);
  // if not enough names, create default ones
  while(parts.length < expected){
    parts.push((parts.length+1).toString());
  }
  return parts;
}

function makeMatrixHTML(idPrefix, size, rowNames, colNames, defaultValueProvider){
  // returns HTML string for matrix inputs (size x size)
  // We only render upper-triangle inputs (i<j) and fill reciprocals automatically with JS
  let html = '<div class="card matrix-card">';
  html += '<h3>' + idPrefix + '</h3>';
  html += '<table class="matrix">';
  // header
  html += '<thead><tr><th></th>';
  for(let j=0;j<size;j++){
    html += '<th>' + (colNames && colNames[j] ? colNames[j] : ('C' + (j+1))) + '</th>';
  }
  html += '</tr></thead>';
  html += '<tbody>';
  for(let i=0;i<size;i++){
    html += '<tr>';
    html += '<th>' + (rowNames && rowNames[i] ? rowNames[i] : ('R' + (i+1))) + '</th>';
    for(let j=0;j<size;j++){
      const name = idPrefix + '_cell_' + i + '_' + j;
      if(i === j){
        html += '<td><input type="number" step="any" readonly value="1" name="' + name + '"></td>';
      } else if (i < j) {
        const defVal = defaultValueProvider ? defaultValueProvider(i,j) : 1;
        html += '<td><input type="number" step="any" min="0.0001" value="' + defVal + '" name="' + name + '"></td>';
      } else {
        html += '<td><input type="number" step="any" readonly value="" name="' + name + '"></td>';
      }
    }
    html += '</tr>';
  }
  html += '</tbody></table></div>';
  return html;
}

function buildMatrices(){
  const nC = parseInt(q('#nCriteria').value);
  const nA = parseInt(q('#nAlternatives').value);
  const criteria = parseNames(q('#criteriaNames').value, nC);
  const alts = parseNames(q('#altNames').value, nA);

  // Build criteria pairwise matrix
  let html = '';
  html += '<input type="hidden" name="nCriteria" value="' + nC + '">';
  html += '<input type="hidden" name="nAlternatives" value="' + nA + '">';

  // send serialized names
  html += '<input type="hidden" name="criteriaNamesRaw" value="' + criteria.map(e=>e.replace(/\\|&|"/g,'')).join('||') + '">';
  html += '<input type="hidden" name="altNamesRaw" value="' + alts.map(e=>e.replace(/\\|&|"/g,'')).join('||') + '">';

  html += makeMatrixHTML('criteria', nC, criteria, criteria, ()=>1);

  // for each criterion, build alt pairwise matrix
  for(let ci=0;ci<nC;ci++){
    const pref = 'alt_for_' + ci;
    html += '<div class="hint">Matriks perbandingan alternatif untuk kriteria: <strong>' + criteria[ci] + '</strong></div>';
    html += makeMatrixHTML(pref, nA, alts, alts, ()=>1);
  }

  q('#matricesArea').innerHTML = html;
  q('#submitArea').style.display = 'block';

  // add JS listener to keep reciprocals consistent
  bindReciprocals();
}

function bindReciprocals(){
  const inputs = qAll('input[type="number"]');
  inputs.forEach(inp=>{
    inp.addEventListener('input', ()=>{
      // parse name like criteria_cell_i_j or alt_for_x_cell_i_j
      const n = inp.name;
      const m = n.match(/(.+)_cell_(\\d+)_(\\d+)$/);
      if(!m) return;
      const base = m[1];
      const i = parseInt(m[2],10);
      const j = parseInt(m[3],10);
      const val = parseFloat(inp.value);
      if(isNaN(val) || val <= 0) return;
      // find reciprocal cell name
      const recipName = base + '_cell_' + j + '_' + i;
      const recip = document.getElementsByName(recipName)[0];
      if(recip){
        recip.value = (1/val).toFixed(6);
      }
    });
  });
}

q('#buildBtn').addEventListener('click', ()=>{
  buildMatrices();
});

</script>
</body>
</html>
