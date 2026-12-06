<?= $this->extend('templates/default') ?>

<?= $this->section('title') ?>Device<?= $this->endSection() ?>

<?= $this->section('breadcrumb') ?>
<a href="/devices" class="ch-backlink">← Retour satellites</a>
<?php if ($room): ?>
    <span class="mx-2 text-gray-300">·</span>
    <a href="/room/index/<?= (int) $room['id'] ?>" class="ch-backlink">← Pièce : <?= esc((string) $room['title']) ?></a>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="mx-auto max-w-[1100px]">

    <form class="ch-card mb-4" method="post">
        <h1 class="text-2xl font-bold mt-0"><?= esc($displayTitle) ?> [<?= esc((string) $device['uuid']) ?>]</h1>
        <div class="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-3">
            <div class="field">
                <label for="title" class="ch-label">Nom</label>
                <input id="title" type="text" name="title" value="<?= esc((string) $device['title']) ?>" class="ch-input">
            </div>
            <div class="field">
                <label for="kind" class="ch-label">Type</label>
                <select id="kind" name="kind" class="ch-input">
                    <?php foreach (['HEATER' => 'Radiateur', 'LIGHT' => 'Lumiere', 'SWITCH' => 'Interrupteur', 'WATERING' => 'Arrosage', 'FAN' => 'Ventilation', '' => 'Indefini'] as $k => $v): ?>
                        <option value="<?= esc($k) ?>" <?= ((string) $device['kind'] === (string) $k) ? 'selected' : '' ?>><?= esc($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="room" class="ch-label">Piece</label>
                <select id="room" name="room" class="ch-input">
                    <option value="0">-</option>
                    <?php foreach ($homes as $home): ?>
                        <optgroup label="<?= esc((string) $home['title']) ?>">
                            <?php foreach ($roomsByHome[(int) $home['id']] as $room): ?>
                                <option value="<?= (int) $room['id'] ?>" <?= ((int) $device['room'] === (int) $room['id']) ? 'selected' : '' ?>><?= esc((string) $room['title']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field flex items-end gap-2">
                <label class="flex items-center"><input type="checkbox" name="reference" value="1" <?= (int) $device['reference'] ? 'checked' : '' ?> class="mr-2"> Reference (temperature)</label>
            </div>
        </div>
        <div class="mt-4 flex gap-2.5">
            <button class="ch-btn ch-btn-danger" name="action" value="DeleteDevice" onclick="return confirm('Supprimer ce satellite ?');">Supprimer</button>
            <a class="ch-btn ch-btn-neutral" href="<?= esc($localUrl) ?>" target="_blank" rel="noreferrer">Acces local</a>
            <button class="ch-btn ch-btn-primary" name="action" value="UpdateDevice">Enregistrer</button>
        </div>
    </form>

    <div class="ch-card">
        <h2 class="text-xl font-bold mt-0">Evolution</h2>
        <canvas id="chart" height="110"></canvas>
    </div>

    <div class="ch-card">
        <h2 class="text-xl font-bold mt-0">Donnees brutes</h2>
        <div class="flex flex-wrap items-end gap-3 mb-4">
            <div class="field">
                <label for="f-from" class="ch-label">Du</label>
                <input id="f-from" type="date" class="ch-input">
            </div>
            <div class="field">
                <label for="f-to" class="ch-label">Au</label>
                <input id="f-to" type="date" class="ch-input">
            </div>
            <div class="field">
                <label for="f-sensor" class="ch-label">Capteur</label>
                <select id="f-sensor" class="ch-input">
                    <option value="">Tous</option>
                    <?php foreach ($sensors as $s): ?>
                        <option value="<?= esc((string) $s['sensor']) ?>"><?= esc((string) $s['sensor']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field flex items-end">
                <button id="f-reset" type="button" class="ch-btn ch-btn-neutral">Réinitialiser</button>
            </div>
        </div>
        <div class="ch-table-wrap">
        <table id="raw-table" class="ch-table">
            <thead><tr><th>Date</th><th>Capteur</th><th>Type</th><th>Valeur</th></tr></thead>
            <tbody></tbody>
        </table>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script>
(async function () {
    const chartEl = document.getElementById('chart');
    const res = await fetch('/device/datachart/<?= (int) $device['id'] ?>');
    const datasets = await res.json();

    const colors = ['#0f766e', '#1d4ed8', '#b45309', '#be185d', '#6d28d9', '#15803d'];
    const normalized = (Array.isArray(datasets) ? datasets : []).map((d, i) => ({
        label: d.label,
        data: d.data,
        parsing: { xAxisKey: 'x', yAxisKey: 'y' },
        borderColor: colors[i % colors.length],
        backgroundColor: colors[i % colors.length],
        pointRadius: 0,
        borderWidth: 2,
        tension: 0.15,
    }));

    new Chart(chartEl, {
        type: 'line',
        data: { datasets: normalized },
        options: {
            responsive: true,
            scales: {
                x: { type: 'time', time: { unit: 'day' } },
            },
        },
    });
})();

$(function () {
    const table = $('#raw-table').DataTable({
        processing: true,
        serverSide: true,
        paging: true,
        searching: true,
        ordering: true,
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        order: [[0, 'desc']],
        language: {
            url: 'https://cdn.datatables.net/plug-ins/1.13.8/i18n/fr-FR.json'
        },
        ajax: {
            url: '/device/datasfordt/<?= (int) $device['id'] ?>',
            type: 'POST',
            data: function (d) {
                d.from = $('#f-from').val();
                d.to = $('#f-to').val();
                d.sensor = $('#f-sensor').val();
            }
        },
        columns: [
            { data: 'created' },
            { data: 'sensor' },
            { data: 'kind' },
            { data: 'value' },
        ],
    });

    $('#f-from, #f-to, #f-sensor').on('change', function () {
        table.draw();
    });
    $('#f-reset').on('click', function () {
        $('#f-from').val('');
        $('#f-to').val('');
        $('#f-sensor').val('');
        table.draw();
    });
});
</script>
<?= $this->endSection() ?>
