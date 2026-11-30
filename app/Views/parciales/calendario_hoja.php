<?php
/**
 * Hoja del calendario: se usa DOS veces en calendario_imprimir.php — como vista previa
 * en pantalla y como el documento que sale en el papel. Por eso vive en un parcial:
 * lo que ves en la vista previa es exactamente lo que se imprime.
 *
 * Espera: $torneo, $bloques (cada uno con titulo + partidos), $equiposPorId, $conMarcadores
 * y, opcional, $subtituloHoja (ej. "Jornadas 10 a 14").
 */
?>
<div class="ficha-titulo">
    <?= escudo_reporte($torneo) ?>
    <h2><?= e($torneo['nombre']) ?></h2>
    <p>
        Calendario de encuentros<?= !empty($torneo['temporada']) ? ' · Temporada ' . e($torneo['temporada']) : '' ?>
        <?= !empty($subtituloHoja) ? ' · ' . e($subtituloHoja) : '' ?>
        <?= !$conMarcadores ? ' · Programación' : '' ?>
    </p>
</div>

<?php foreach ($bloques as $bloque): ?>
<h3><?= e($bloque['titulo']) ?></h3>
<?php // --junta: cada jornada son pocos partidos y conviene que no se parta entre dos
      // hojas. Las tablas largas (reporte de equipo) no llevan esta clase a propósito:
      // una tabla que no cabe en una página y pide no partirse termina recortada. ?>
<table class="ficha-tabla ficha-tabla--junta">
    <thead>
        <tr>
            <th style="width:16%;">Fecha</th>
            <th style="width:9%;">Hora</th>
            <th>Local</th>
            <?php if ($conMarcadores): ?><th style="width:11%;">Resultado</th><?php endif; ?>
            <th>Visitante</th>
            <th style="width:20%;">Cancha / Sede</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($bloque['partidos'] as $p): ?>
        <?php
            $local = $equiposPorId[$p['equipo_local']] ?? null;
            $visit = $equiposPorId[$p['equipo_visitante']] ?? null;
            $jugado = ($p['estado'] ?? '') === 'jugado';
        ?>
        <tr>
            <td><?= e(formatear_fecha_larga($p['fecha'])) ?></td>
            <td><?= e($p['hora']) ?><?php if (($p['fase'] ?? '') === FASE_UBICACION && trim((string) ($p['etiqueta'] ?? '')) !== ''): ?><div style="font-size:85%;font-weight:600;"><?= e($p['etiqueta']) ?></div><?php endif; ?></td>
            <td><?= e($local['nombre'] ?? '—') ?></td>
            <?php if ($conMarcadores): ?>
            <td style="text-align:center;">
                <?= $jugado ? (int) $p['marcador_local'] . ' - ' . (int) $p['marcador_visitante'] : 'vs' ?>
            </td>
            <?php endif; ?>
            <td><?= e($visit['nombre'] ?? '—') ?></td>
            <td><?= e($p['cancha'] ?? '') !== '' ? e($p['cancha']) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endforeach; ?>

<div class="ficha-pie">
    <p>Generado el <?= e(date('d/m/Y')) ?> · <?= e(SITE_ORIGIN . url_copa('calendario.php')) ?></p>
    <p>MJ Control Systems · Plataformas web inteligentes, control total de tu negocio.</p>
</div>
