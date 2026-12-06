<?php
// Enlaces de la ficha hacia los perfiles. En pantalla, cada nombre lleva a su página;
// al imprimir, el CSS de la hoja los deja como texto plano — un PDF con subrayados
// azules parece borrador. El guion largo se conserva cuando no hay a quién enlazar.
if (!function_exists('ficha_enlace_jugador')) {
    function ficha_enlace_jugador(array $jugadoresPorId, $jugadorId): string
    {
        $j = $jugadoresPorId[(int) ($jugadorId ?? 0)] ?? null;
        if ($j === null) {
            return e(jugador_nombre(null)); // "Sin identificar" o el guion que corresponda
        }
        return '<a href="' . e(url_copa('jugador.php?id=' . (int) $j['id'])) . '" class="text-decoration-none">' . e(jugador_nombre($j)) . '</a>';
    }

    function ficha_enlace_equipo(array $equiposPorId, $equipoId): string
    {
        $eq = $equiposPorId[(int) ($equipoId ?? 0)] ?? null;
        if ($eq === null) {
            return '—';
        }
        return '<a href="' . e(url_copa('equipo.php?id=' . (int) $eq['id'])) . '" class="text-decoration-none">' . e($eq['nombre']) . '</a>';
    }
}
?>
<div class="solo-pantalla">
<header class="hero-copa" style="padding-bottom:3rem;">
    <div class="container">
        <p class="kicker mb-2"><i class="bi bi-calendar3 me-1"></i><?= e(formatear_fecha_larga($partido['fecha'])) ?> · <?= e($partido['hora']) ?></p>
        <?php // flex-nowrap + flex:1 en cada equipo: con anchos fijos del 40% más el VS y
              // el espacio entre columnas, en un teléfono la suma pasaba del 100% y el
              // visitante se dibujaba DEBAJO del local. Ahora cada equipo toma el espacio
              // que hay, los nombres se encogen, y los tres bloques siempre van en línea. ?>
        <div class="d-flex flex-nowrap align-items-center justify-content-center gap-3 text-center partido-hero">
            <a href="<?= url_copa('equipo.php?id=' . $local['id']) ?>" class="d-flex flex-column align-items-center gap-2 text-decoration-none text-white partido-hero-equipo">
                <?= logo_equipo($local, 72) ?>
                <span class="fw-bold"><?= e($local['nombre']) ?></span>
            </a>
            <div class="fs-1 fw-bold text-white flex-shrink-0">
                <?php if ($jugado): ?>
                    <?= (int) $partido['marcador_local'] ?> - <?= (int) $partido['marcador_visitante'] ?>
                <?php else: ?>
                    VS
                <?php endif; ?>
                <?php if (es_voleibol($deporte) && voleibol_texto_sets($partido) !== ''): ?>
                <div class="fs-6 fw-normal opacity-75"><?= e(voleibol_texto_sets($partido)) ?></div>
                <?php endif; ?>
                <?php if ($jugado && partido_texto_penales($partido) !== ''): ?>
                <div class="fs-6 fw-semibold opacity-75"><?= e(partido_texto_penales($partido)) ?></div>
                <?php endif; ?>
            </div>
            <a href="<?= url_copa('equipo.php?id=' . $visit['id']) ?>" class="d-flex flex-column align-items-center gap-2 text-decoration-none text-white partido-hero-equipo">
                <?= logo_equipo($visit, 72) ?>
                <span class="fw-bold"><?= e($visit['nombre']) ?></span>
            </a>
        </div>
        <?php if (!empty($partido['por_default'])): ?>
        <p class="text-center mt-2 mb-0">
            <span class="badge rounded-pill text-bg-warning"><i class="bi bi-flag me-1"></i>Ganado por default (W.O.)</span>
        </p>
        <?php endif; ?>
        <p class="text-center mt-3 mb-0" style="color:rgba(255,255,255,.75);">
            <i class="bi bi-geo-alt me-1"></i><?= e($partido['cancha']) ?>
            <?php if (!empty($partido['arbitro'])): ?> · <i class="bi bi-person-badge me-1"></i>Árbitro: <?= e($partido['arbitro']) ?><?php endif; ?>
        </p>
        <?php if ($hayFicha): ?>
        <div class="text-center mt-3 d-flex justify-content-center gap-2 flex-wrap">
            <button type="button" class="btn btn-outline-luz btn-sm rounded-pill px-3 btn-imprimir-pdf"><i class="bi bi-download me-1"></i>Descargar PDF</button>
            <?php if ($jugado): ?>
            <a href="<?= url_copa('partido_imagen.php?id=' . $id) ?>" class="btn btn-outline-luz btn-sm rounded-pill px-3"><i class="bi bi-image me-1"></i>Imagen para compartir</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</header>

<section class="seccion pt-4">
    <div class="container" style="max-width:760px;">
        <?php if (!$hayFicha): ?>
            <div class="card-suave p-4 text-center text-muted">
                <i class="bi bi-clock-history fs-3 d-block mb-2 opacity-50"></i>
                Este partido todavía no se ha jugado.
            </div>
        <?php elseif (empty($eventos) && empty($alineacion)): ?>
            <div class="card-suave p-4 text-center text-muted">
                <i class="bi bi-clipboard-data fs-3 d-block mb-2 opacity-50"></i>
                Todavía no se ha cargado la ficha de este partido.
            </div>
        <?php else: ?>

            <?php if (!empty($alineacion)): ?>
            <?php // Alineaciones: quién arrancó de titular (círculo verde), quién esperó en
                  // la banca y en qué posición jugó cada uno ese día. ?>
            <div class="card-suave p-4 mb-3">
                <h6 class="text-uppercase small fw-bold text-muted mb-3"><i class="bi bi-diagram-3 me-1"></i>Alineaciones</h6>
                <div class="row g-3">
                    <?php foreach ([$local, $visit] as $equipoLado): ?>
                    <div class="col-md-6">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <?= logo_equipo($equipoLado, 30) ?>
                            <span class="fw-semibold small"><?= e($equipoLado['nombre']) ?></span>
                        </div>
                        <?php foreach ([true, false] as $esTitular): ?>
                            <?php $lista = alineacion_de_equipo($alineacion, $jugadoresPorId, (int) $equipoLado['id'], $esTitular, $deporte); ?>
                            <?php if (empty($lista)) { continue; } ?>
                            <div class="small text-uppercase text-muted fw-semibold mt-2 mb-1" style="font-size:.7rem;"><?= $esTitular ? 'Titulares' : 'Banca' ?></div>
                            <ul class="list-unstyled mb-0 small">
                                <?php foreach ($lista as $fila): ?>
                                <li class="d-flex align-items-center gap-2 py-1">
                                    <span class="punto-titular<?= $esTitular ? ' es-titular' : '' ?>"></span>
                                    <span class="fw-semibold">#<?= e($fila['jugador']['dorsal']) ?></span>
                                    <span class="flex-grow-1"><?= e($fila['jugador']['nombre']) ?></span>
                                    <span class="badge rounded-pill text-bg-light border"><?= e(posicion_label($deporte, $fila['posicion'], true)) ?></span>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($goles)): ?>
            <div class="card-suave p-4 mb-3">
                <h6 class="text-uppercase small fw-bold text-muted mb-3"><?= icono_balon_img($deporte, 18) ?> <?= e(etiqueta_anotaciones($deporte)) ?></h6>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($goles as $ev): ?>
                    <li class="mb-2 small"><span class="fw-semibold"><?= e($equiposPorId[$ev['equipo_id']]['nombre'] ?? '') ?>:</span> <?= e(evento_descripcion($ev, $jugadoresPorId, $deporte)) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <?php if (!empty($amarillas)): ?>
            <div class="card-suave p-4 mb-3">
                <h6 class="text-uppercase small fw-bold text-muted mb-3"><i class="bi bi-square-fill text-warning me-1"></i><?= e(etiqueta_faltas_leves($deporte)) ?></h6>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($amarillas as $ev): ?>
                    <li class="mb-2 small"><span class="fw-semibold"><?= e($equiposPorId[$ev['equipo_id']]['nombre'] ?? '') ?>:</span> <?= e(evento_descripcion($ev, $jugadoresPorId, $deporte)) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php // Expulsión por acumulación en ambos deportes: 5 faltas (FIBA) o doble amarilla (IFAB) ?>
                <?php $expulsados = array_filter(faltas_por_jugador($amarillas), fn($n) => $n >= limite_faltas_expulsion($deporte)); ?>
                <?php foreach ($expulsados as $jid => $n): ?>
                <p class="small text-danger fw-semibold mt-2 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= e(jugador_nombre($jugadoresPorId[$jid] ?? null)) ?> — <?= e(forma_genero($torneo['genero'] ?? null, 'expulsado', 'expulsada')) ?> por <?= e(texto_expulsion_acumulacion($deporte, $n)) ?>.</p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($rojas)): ?>
            <div class="card-suave p-4 mb-3">
                <h6 class="text-uppercase small fw-bold text-muted mb-3"><i class="bi bi-square-fill text-danger me-1"></i><?= e(etiqueta_faltas_graves($deporte)) ?></h6>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($rojas as $ev): ?>
                    <li class="mb-2 small"><span class="fw-semibold"><?= e($equiposPorId[$ev['equipo_id']]['nombre'] ?? '') ?>:</span> <?= e(evento_descripcion($ev, $jugadoresPorId, $deporte)) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <?php if (!empty($cambios)): ?>
            <div class="card-suave p-4 mb-3">
                <h6 class="text-uppercase small fw-bold text-muted mb-3"><i class="bi bi-arrow-left-right text-info me-1"></i>Cambios</h6>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($cambios as $ev): ?>
                    <li class="mb-2 small"><span class="fw-semibold"><?= e($equiposPorId[$ev['equipo_id']]['nombre'] ?? '') ?>:</span> <?= e(evento_descripcion($ev, $jugadoresPorId, $deporte)) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

        <?php endif; ?>

        <?php if (!empty($partido['observaciones'])): ?>
        <div class="card-suave p-4">
            <h6 class="text-uppercase small fw-bold text-muted mb-2">Observaciones</h6>
            <p class="mb-0 small"><?= nl2br(e($partido['observaciones'])) ?></p>
        </div>
        <?php endif; ?>
    </div>
</section>
</div>

<?php // Ficha imprimible: solo se muestra en el PDF/impresión (ver @media print en style.css).
      // Es un documento aparte -no la página web recortada- con el mismo look de un formulario
      // de arbitraje lleno a mano: sin logos grandes ni fondo de color, solo los datos. ?>
<div class="solo-impresion ficha-imprimir">
    <div class="ficha-titulo">
        <?= escudo_reporte($torneo) ?>
        <h2><?= e($torneo['nombre']) ?></h2>
        <p>Ficha oficial de partido</p>
    </div>

    <table class="ficha-datos">
        <tr>
            <td><strong>Equipo local</strong></td><td><?= e($local['nombre']) ?></td>
            <td><strong>Equipo visitante</strong></td><td><?= e($visit['nombre']) ?></td>
        </tr>
        <tr>
            <td><strong>Marcador</strong></td><td><?= $jugado ? e(partido_resultado_texto($partido)) : '—' ?></td>
            <td><strong>Fecha</strong></td><td><?= e(formatear_fecha_larga($partido['fecha'])) . ' · ' . e($partido['hora']) ?></td>
        </tr>
        <tr>
            <td><strong>Cancha</strong></td><td><?= ficha_valor($partido['cancha']) ?></td>
            <td><strong>Árbitro</strong></td><td><?= empty($partido['arbitro']) ? '<span class="ficha-linea-blanco"></span>' : e($partido['arbitro']) ?></td>
        </tr>
        <?php if (!empty($partido['por_default'])): ?>
        <tr>
            <td><strong>Resultado</strong></td>
            <td colspan="3"><strong>Ganado por default (W.O.)</strong> — marcador reglamentario; no se registran <?= e(mb_strtolower(etiqueta_anotaciones($deporte))) ?> individuales.</td>
        </tr>
        <?php endif; ?>
    </table>

    <h3><?= DEPORTES[deporte_clave($deporte)]['emoji'] ?> <?= e(etiqueta_anotaciones($deporte)) ?></h3>
    <table class="ficha-tabla">
        <thead><tr><th>Min.</th><th>Equipo</th><th>Jugador</th><th>Tipo</th><th>Asistencia</th></tr></thead>
        <tbody>
            <?php foreach ($goles as $ev): ?>
            <tr>
                <td><?= $ev['minuto'] !== null ? e((string) $ev['minuto']) . "'" : '—' ?></td>
                <td><?= ficha_enlace_equipo($equiposPorId, $ev['equipo_id']) ?></td>
                <td><?= ficha_enlace_jugador($jugadoresPorId, $ev['jugador_id'] ?? 0) ?></td>
                <td><?= e(tipos_anotacion_label($deporte)[$ev['tipo_gol'] ?? ''] ?? '—') ?></td>
                <td><?= !empty($ev['asistencia_jugador_id']) ? ficha_enlace_jugador($jugadoresPorId, $ev['asistencia_jugador_id']) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($goles)): ?><tr><td colspan="5">Sin <?= e(mb_strtolower(etiqueta_anotaciones($deporte))) ?> registrados.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h3>🟨 <?= e(etiqueta_faltas_leves($deporte)) ?></h3>
    <table class="ficha-tabla">
        <thead><tr><th>Min.</th><th>Equipo</th><th>Jugador</th></tr></thead>
        <tbody>
            <?php foreach ($amarillas as $ev): ?>
            <tr>
                <td><?= $ev['minuto'] !== null ? e((string) $ev['minuto']) . "'" : '—' ?></td>
                <td><?= ficha_enlace_equipo($equiposPorId, $ev['equipo_id']) ?></td>
                <td><?= ficha_enlace_jugador($jugadoresPorId, $ev['jugador_id'] ?? 0) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($amarillas)): ?><tr><td colspan="3">Sin <?= e(mb_strtolower(etiqueta_faltas_leves($deporte))) ?> registradas.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h3>🟥 <?= e(etiqueta_faltas_graves($deporte)) ?></h3>
    <table class="ficha-tabla">
        <thead><tr><th>Min.</th><th>Equipo</th><th>Jugador</th><th>Motivo</th></tr></thead>
        <tbody>
            <?php foreach ($rojas as $ev): ?>
            <tr>
                <td><?= $ev['minuto'] !== null ? e((string) $ev['minuto']) . "'" : '—' ?></td>
                <td><?= ficha_enlace_equipo($equiposPorId, $ev['equipo_id']) ?></td>
                <td><?= ficha_enlace_jugador($jugadoresPorId, $ev['jugador_id'] ?? 0) ?></td>
                <td><?= e(motivos_falta_grave_label($deporte)[$ev['motivo'] ?? ''] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($rojas)): ?><tr><td colspan="4">Sin <?= e(mb_strtolower(etiqueta_faltas_graves($deporte))) ?> registradas.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h3>🔄 Cambios</h3>
    <table class="ficha-tabla">
        <thead><tr><th>Min.</th><th>Equipo</th><th>Sale</th><th>Entra</th></tr></thead>
        <tbody>
            <?php foreach ($cambios as $ev): ?>
            <tr>
                <td><?= $ev['minuto'] !== null ? e((string) $ev['minuto']) . "'" : '—' ?></td>
                <td><?= ficha_enlace_equipo($equiposPorId, $ev['equipo_id']) ?></td>
                <td><?= ficha_enlace_jugador($jugadoresPorId, $ev['jugador_id'] ?? 0) ?></td>
                <td><?= e(jugador_nombre($jugadoresPorId[(int) ($ev['jugador_entra_id'] ?? 0)] ?? null)) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($cambios)): ?><tr><td colspan="4">Sin cambios registrados.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h3>Observaciones</h3>
    <p class="ficha-observaciones"><?= !empty($partido['observaciones']) ? nl2br(e($partido['observaciones'])) : '—' ?></p>

    <div class="ficha-firma">
        <div class="ficha-firma-linea">Firma del árbitro</div>
    </div>

    <div class="ficha-pie">
        <?php if ($usuarioImprime): ?>
        <p>Impreso por: <?= e($usuarioImprime['nombre'] ?: $usuarioImprime['email']) ?> · <?= e(date('d/m/Y H:i')) ?></p>
        <?php endif; ?>
        <p>MJ Control Systems · <?= e(LEMA_PLATAFORMA) ?></p>
        <p>Contrataciones: <?= e(CONTACTO_PLATAFORMA) ?></p>
    </div>
</div>

<?php // El auto-print de ?imprimir=1 vive en assets/js/app.js (data-imprimir-al-cargar):
      // un <script> inline aquí quedaba BLOQUEADO por el CSP del sitio y nunca corría. ?>
<?php if ($hayFicha && ($_GET['imprimir'] ?? '') === '1'): ?>
<span data-imprimir-al-cargar hidden></span>
<?php endif; ?>
