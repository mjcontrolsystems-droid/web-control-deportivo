<?php
/**
 * Hoja de la nómina. Se pinta dos veces: la vista previa en pantalla y la copia que sale
 * en papel.
 *
 * Las casillas ya no se llenan solo con lapicero. En la vista previa son casillas de
 * verdad: el capitán marca desde el teléfono a quién trae, y al imprimir la X aparece ya
 * puesta en el papel. Marcar veinte cuadritos a mano, parado en la cancha y con el juego
 * por empezar, era el paso donde se equivocaban.
 *
 * Nada de esto se guarda: es una ayuda para imprimir, no un registro. Quien no marque
 * nada obtiene la hoja en blanco de siempre y la llena con lapicero.
 *
 * $modoHoja distingue las dos copias: 'pantalla' lleva las casillas marcables y
 * 'impresion' los cuadritos que se pintan solos con lo que se marcó arriba (ver app.js).
 */
$modoHoja = $modoHoja ?? 'impresion';
$linea = '<span style="display:inline-block;border-bottom:1px solid #000;min-width:160px;">&nbsp;</span>';
?>
<div class="ficha-titulo">
    <?= escudo_reporte($torneo) ?>
    <h2>Nómina de <?= e($equipo['nombre']) ?></h2>
    <p>
        <?= e($torneo['nombre']) ?><?= !empty($torneo['temporada']) ? ' · Temporada ' . e($torneo['temporada']) : '' ?>
        · Se entrega al árbitro antes del encuentro
    </p>
</div>

<?php // ---------- Datos del encuentro: impresos si se conocen, en blanco si no ---------- ?>
<table class="ficha-datos">
    <tr>
        <?php // En fases finales va el nombre del encuentro ("Semifinal", "Partido A…"):
              // el número de jornada de esos partidos no existe para nadie. ?>
        <?php $etapaHoja = $partidoHoja !== null ? partido_nombre_fase($partidoHoja) : ''; ?>
        <td><strong><?= $etapaHoja !== '' ? 'Encuentro' : 'Jornada' ?></strong></td>
        <td><?= $partidoHoja === null ? $linea : ($etapaHoja !== '' ? e($etapaHoja) : (int) $partidoHoja['jornada']) ?></td>
        <td><strong>Fecha</strong></td>
        <td><?= $partidoHoja !== null ? e(formatear_fecha_corta((string) $partidoHoja['fecha'])) . ' · ' . e((string) $partidoHoja['hora']) : $linea ?></td>
    </tr>
    <tr>
        <td><strong>Rival</strong></td>
        <td><?= $rival !== null ? e($rival['nombre']) : $linea ?></td>
        <td><strong>Condición</strong></td>
        <td><?= $condicion !== '' ? e($condicion) : $linea ?></td>
    </tr>
</table>

<?php // Se marca a los PRESENTES que jugarán, no a los titulares: en estas ligas hay
      // cambios libres y al final participan todos los que llegaron. Lo que el árbitro
      // necesita verificar es quiénes están habilitados para entrar en algún momento. ?>
<p style="font-size:12px;margin:10px 0 6px;">
    Marque con <strong>X</strong> la casilla de los jugadores <strong>presentes que participarán
    en este encuentro</strong>. Quien no esté marcado no podrá ingresar al terreno de juego.
</p>

<?php if ($modoHoja === 'pantalla' && !empty($plantilla)): ?>
<p class="small text-muted mb-3 solo-pantalla">
    <i class="bi bi-hand-index me-1"></i>Puedes marcarlos aquí antes de imprimir y salen con la X ya puesta.
    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 ms-2" data-marcar-todos>
        Marcar todos
    </button>
    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 ms-1" data-desmarcar-todos>
        Ninguno
    </button>
</p>
<?php endif; ?>

<table class="ficha-tabla">
    <thead>
        <tr>
            <th style="width:9%;">Juega</th>
            <th style="width:10%;">#</th>
            <th>Jugador</th>
            <th style="width:24%;">Observación</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($plantilla as $j): $jid = (int) $j['id']; ?>
        <tr>
            <td style="text-align:center;">
                <?php // Un SUSPENDIDO no puede jugar: su casilla va bloqueada y "Marcar
                      // todos" lo salta, para que nadie lo anote por descuido. En el papel
                      // sale con una X roja en vez del cuadrito, así tampoco se llena a mano.
                      // Al que debe multa no se le bloquea: puede pagar en la cancha. ?>
                <?php $bloqueado = isset($suspendidos[$jid]); ?>
                <?php if ($modoHoja === 'pantalla'): ?>
                    <?php if ($bloqueado): ?>
                    <span class="check-juega-bloqueado" title="Suspendido: no puede jugar">
                        <input type="checkbox" class="check-juega" data-jugador="<?= $jid ?>" disabled
                               aria-label="<?= e($j['nombre']) ?> está suspendido y no puede jugar">
                        <i class="bi bi-lock-fill"></i>
                    </span>
                    <?php else: ?>
                    <input type="checkbox" class="check-juega" data-jugador="<?= $jid ?>"
                           aria-label="Marcar a <?= e($j['nombre']) ?> como presente">
                    <?php endif; ?>
                <?php else: ?>
                    <span class="casilla-juega<?= $bloqueado ? ' casilla-juega--bloqueada' : '' ?>" data-jugador="<?= $jid ?>"></span>
                <?php endif; ?>
            </td>
            <td><strong><?= e($j['dorsal']) ?></strong></td>
            <td><?= e($j['nombre']) ?></td>
            <?php $claseEstado = isset($suspendidos[$jid]) || isset($deudores[$jid]) ? 'estado-mal' : (!empty($alBorde[$jid]['al_borde']) ? 'estado-aviso' : ''); ?>
            <td style="font-size:11px;" class="<?= $claseEstado ?>">
                <?php // Lo que la mesa debe verificar antes de dejarlo entrar, en orden de
                      // gravedad: primero lo que le impide jugar, y solo si está limpio, el
                      // aviso de que va a la próxima amarilla. ?>
                <?php if (isset($suspendidos[$jid])): ?>
                    <strong>SUSPENDIDO</strong> — no puede jugar
                <?php elseif (isset($deudores[$jid])): ?>
                    <strong>DEBE <?= e(sancion_monto_texto($torneo, (float) $deudores[$jid]['total'])) ?></strong> — paga antes de entrar
                <?php elseif (!empty($alBorde[$jid]['al_borde'])): ?>
                    <?php // Aviso, no impedimento: puede jugar, pero el capitán tiene que
                          // saber que con una amarilla más lo pierde la próxima fecha. ?>
                    <?= (int) $alBorde[$jid]['hacia_suspension'] ?> amarillas — con otra, se suspende
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($plantilla)): ?>
        <tr><td colspan="4">Este equipo todavía no tiene jugadores registrados.</td></tr>
        <?php endif; ?>
    </tbody>
</table>

<?php // ---------- Firmas: lo que convierte el papel en un acta ---------- ?>
<table class="ficha-datos" style="margin-top:26px;">
    <tr>
        <td style="width:50%;text-align:center;padding-top:24px;">
            <span style="display:inline-block;border-top:1px solid #000;min-width:200px;padding-top:4px;">Firma del capitán</span>
        </td>
        <td style="width:50%;text-align:center;padding-top:24px;">
            <span style="display:inline-block;border-top:1px solid #000;min-width:200px;padding-top:4px;">Firma del árbitro / mesa</span>
        </td>
    </tr>
</table>

<div class="ficha-pie">
    <p>Generado el <?= e(date('d/m/Y H:i')) ?> · <?= e(SITE_ORIGIN . url_copa('nomina.php?id=' . (int) $equipo['id'])) ?></p>
    <p>MJ Control Systems · Plataformas web inteligentes, control total de tu negocio.</p>
</div>
