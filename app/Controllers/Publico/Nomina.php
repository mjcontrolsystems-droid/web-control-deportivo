<?php
declare(strict_types=1);

/**
 * Nómina imprimible del equipo para entregar al árbitro.
 *
 * Es el papel de toda liga real: el capitán marca con lapicero quiénes van de titulares,
 * firma, y se lo entrega a la mesa antes del pitazo. La app imprime la lista con las
 * casillas VACÍAS a propósito — la decisión de quién juega se toma en la cancha viendo
 * quién llegó, no en la pantalla.
 *
 * Es pública como la hoja de solvencia: así cada capitán la imprime solo, sin pedírsela
 * al organizador. De paso, la hoja le avisa al árbitro quién está suspendido o debe
 * multa, que es justo lo que la mesa necesita verificar.
 */

$torneo = copa_actual();
$equipos = equipos_listar($torneo['id']);

$id = (int) ($_GET['id'] ?? 0);
$equipo = db_buscar_por_id($equipos, $id);
if (!$equipo) {
    vista_404_copa('Equipo no encontrado', url_copa('equipos.php'), 'Volver a equipos');
}

$equiposPorId = [];
foreach ($equipos as $eq) {
    $equiposPorId[$eq['id']] = $eq;
}

$deporte = $torneo['deporte'] ?? null;
$jugadoresTodos = jugadores_listar($torneo['id']);
$jugadoresPorId = jugadores_por_id($jugadoresTodos);

// Solo los activos: un jugador dado de baja no debe ni aparecer en el papel.
$plantilla = array_values(array_filter(
    $jugadoresTodos,
    // ...ni uno con la inscripción pendiente: todavía no está aprobado para jugar.
    fn($j) => (int) $j['equipo_id'] === $id && jugador_habilitado_plantilla($j)
));
usort($plantilla, fn($a, $b) => (int) $a['dorsal'] <=> (int) $b['dorsal']);

// --- El partido de la hoja: el pedido por URL, o el próximo del equipo ---
//
// El selector de arriba ofrecía SOLO los encuentros no jugados, y eso dejaba fuera dos
// casos reales de una liga con dobletes:
//   - un equipo juega dos veces la misma jornada, se captura el primero, y el segundo
//     seguía sin jugarse pero ya no había forma cómoda de llegar a su nómina si el
//     primero se marcó jugado antes de imprimir;
//   - la nómina de un encuentro YA jugado no se podía volver a sacar, y a veces hace
//     falta (se perdió el papel, hay un reclamo, se archiva la temporada).
//
// Ahora se listan los encuentros de alrededor: los últimos jugados y todos los que
// faltan. Y se etiquetan con fecha Y rival, porque dos partidos de la misma jornada
// tienen la misma fecha o casi, y solo el rival los distingue.
$partidos = partidos_listar($torneo['id']);
$partidoIdPedido = (int) ($_GET['partido'] ?? 0);
$partidoHoja = null;
$partidosDelEquipo = [];
foreach ($partidos as $p) {
    $esDelEquipo = (int) $p['equipo_local'] === $id || (int) $p['equipo_visitante'] === $id;
    if (!$esDelEquipo) {
        continue;
    }
    $partidosDelEquipo[] = $p;
    if ((int) $p['id'] === $partidoIdPedido) {
        $partidoHoja = $p;
    }
}
usort($partidosDelEquipo, fn($a, $b) => strcmp((string) $a['fecha'] . $a['hora'], (string) $b['fecha'] . $b['hora']));

$pendientes = array_values(array_filter($partidosDelEquipo, fn($p) => ($p['estado'] ?? '') !== 'jugado'));
$jugadosDelEquipo = array_values(array_filter($partidosDelEquipo, fn($p) => ($p['estado'] ?? '') === 'jugado'));

// --- Solo se habilita la jornada en curso ---
// La nómina lleva quién está suspendido y quién debe multa, y eso depende de los
// resultados y tarjetas de las fechas anteriores. Si se imprimía la de una jornada
// futura, salía con datos que todavía no existían y el árbitro recibía una hoja vieja.
// Por eso solo se abre la jornada que le toca al equipo (la primera que tiene sin
// jugar, aunque tenga dos partidos en ella) y las ya jugadas, para reimprimir.
// Las siguientes se ven bloqueadas y se habilitan solas al capturar la jornada actual.
//
// En las fases finales (semifinal, final, partidos de ubicación) el número de jornada
// no significa nada, así que ahí se habilita por FECHA: los encuentros del primer día
// que le queda al equipo (p. ej. el sábado de semis), y los siguientes al jugarse ese.
$pendientesRegulares = array_values(array_filter($pendientes, fn($p) => ($p['fase'] ?? 'grupos') === 'grupos'));
$jornadaHabilitada = $pendientesRegulares !== []
    ? min(array_map(fn($p) => (int) ($p['jornada'] ?? 0), $pendientesRegulares))
    : null;
$fechaHabilitada = ($jornadaHabilitada === null && $pendientes !== [])
    ? min(array_map(fn($p) => (string) ($p['fecha'] ?? ''), $pendientes))
    : null;
$nominaHabilitada = function (array $p) use ($jornadaHabilitada, $fechaHabilitada): bool {
    if (($p['estado'] ?? '') === 'jugado') {
        return true;
    }
    if ($jornadaHabilitada !== null) {
        return ($p['fase'] ?? 'grupos') === 'grupos' && (int) ($p['jornada'] ?? 0) === $jornadaHabilitada;
    }
    return $fechaHabilitada !== null && (string) ($p['fecha'] ?? '') === $fechaHabilitada;
};
// Cómo se le dice al usuario qué está habilitado: "la Jornada 15" o "el encuentro del 05 Dic".
$textoHabilitado = $jornadaHabilitada !== null
    ? 'la Jornada ' . $jornadaHabilitada
    : ($fechaHabilitada !== null ? 'el encuentro del ' . formatear_fecha_corta($fechaHabilitada) : '');

// Pidieron por enlace una jornada que todavía no toca: se muestra la de la jornada en
// curso con un aviso, en vez de imprimir una hoja con tarjetas desactualizadas.
$pedidoBloqueado = false;
if ($partidoHoja !== null && !$nominaHabilitada($partidoHoja)) {
    $pedidoBloqueado = true;
    $partidoHoja = null;
}

if ($partidoHoja === null) {
    // Sin encuentro pedido: el primero de la jornada en curso. Si ya se jugó todo, el
    // último — así la hoja nunca sale en blanco al final de la temporada.
    foreach ($pendientes as $p) {
        if ($nominaHabilitada($p)) {
            $partidoHoja = $p;
            break;
        }
    }
    $partidoHoja ??= end($jugadosDelEquipo) ?: null;
}

// Los dos últimos jugados van primero para poder reimprimir la fecha recién pasada, que
// es cuando más se pide; después todo lo que falta.
$proximosDelEquipo = array_merge(array_slice($jugadosDelEquipo, -2), $pendientes);

// --- Avisos que el árbitro debe ver junto a cada nombre ---
$suspendidos = [];
if ($partidoHoja !== null && torneo_aplica_suspensiones($torneo)) {
    foreach (disciplina_suspendidos_para_partido($torneo['id'], $partidoHoja, $torneo, $partidos, $jugadoresPorId) as $jid => $info) {
        $suspendidos[$jid] = $info;
    }
}
// Quién va a la próxima amarilla. No bloquea a nadie — es un aviso para el capitán, que
// es quien decide si lo arriesga o lo cuida para la siguiente fecha.
$alBorde = disciplina_acumulacion($torneo['id'], $torneo, $partidos);

$deudores = [];
if (torneo_cobra_multas($torneo) && torneo_bloquea_morosos($torneo)) {
    // Solo la deuda exigible PARA este encuentro: multas de jornadas anteriores. Una
    // tarjeta de esta misma jornada se paga antes de la siguiente, no bloquea hoy.
    // En fases finales no hay jornada: se cobra lo de los días anteriores al encuentro.
    if ($partidoHoja === null) {
        $deudores = sanciones_deuda_por_jugador($torneo['id']);
    } elseif (($partidoHoja['fase'] ?? 'grupos') !== 'grupos') {
        $deudores = sanciones_filtrar_vigentes_antes_de(sanciones_listar($torneo['id'], SANCION_PENDIENTE), $partidos, (string) $partidoHoja['fecha']);
    } else {
        $deudores = sanciones_deuda_vigente_para_jornada($torneo['id'], $partidos, (int) ($partidoHoja['jornada'] ?? 0));
    }
}

$rival = null;
$condicion = '';
if ($partidoHoja !== null) {
    $esLocal = (int) $partidoHoja['equipo_local'] === $id;
    $rival = $equiposPorId[$esLocal ? (int) $partidoHoja['equipo_visitante'] : (int) $partidoHoja['equipo_local']] ?? null;
    $condicion = $esLocal ? 'Local' : 'Visitante';
}

$jugadoresEnCancha = torneo_jugadores_en_cancha($torneo);

$titulo_pagina = 'Nómina de ' . $equipo['nombre'] . ' — ' . $torneo['nombre'];
$pagina_activa = 'equipos';

vista_publica('publico/nomina', compact(
    'alBorde',
    'condicion',
    'deporte',
    'deudores',
    'equipo',
    'equiposPorId',
    'jornadaHabilitada',
    'jugadoresEnCancha',
    'nominaHabilitada',
    'pedidoBloqueado',
    'pagina_activa',
    'partidoHoja',
    'textoHabilitado',
    'plantilla',
    'proximosDelEquipo',
    'rival',
    'suspendidos',
    'titulo_pagina',
    'torneo'
));
