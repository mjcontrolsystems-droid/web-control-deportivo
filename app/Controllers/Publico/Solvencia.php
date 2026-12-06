<?php
declare(strict_types=1);

/**
 * Hoja de solvencia: qué jugadores NO pueden jugar por tener multas pendientes.
 *
 * Es la pieza que hace útil todo el control de sanciones en una liga real: el organizador
 * la abre en el celular al llegar a la cancha o la imprime y se la da al árbitro, y decide
 * quién entra SIN depender de haber capturado la alineación en la app. Funciona aunque los
 * datos del partido se registren días después.
 *
 * Por jornada (?jornada=N) o de toda la copa. Es pública a propósito: así el capitán de
 * cada equipo puede consultarla antes del partido y llegar pagando.
 */

$torneo = copa_actual();

$equipos = equipos_listar($torneo['id']);
$equiposPorId = [];
foreach ($equipos as $eq) {
    $equiposPorId[$eq['id']] = $eq;
}
$jugadores = jugadores_listar($torneo['id']);
$jugadoresPorId = jugadores_por_id($jugadores);

$partidos = partidos_listar($torneo['id']);
$jornadas = partidos_por_jornada($partidos);

// Jornada a mostrar: la elegida, o la próxima con partidos programados.
$jornadaElegida = isset($_GET['jornada']) ? (int) $_GET['jornada'] : 0;
if ($jornadaElegida === 0 || !isset($jornadas[$jornadaElegida])) {
    $jornadaElegida = null;
    foreach ($jornadas as $num => $lista) {
        if (count(array_filter($lista, fn($p) => ($p['estado'] ?? '') === 'programado')) > 0) {
            $jornadaElegida = $num;
            break;
        }
    }
    if ($jornadaElegida === null && !empty($jornadas)) {
        $jornadaElegida = max(array_keys($jornadas));
    }
}

// Fases finales (semifinal, final, partidos de ubicación): no son de ninguna jornada,
// así que se eligen por DÍA. Sin esto, en semis no había forma de revisar quién no
// puede jugar. Se abre sola la primera fecha pendiente cuando ya no quedan jornadas.
$diasFinales = array_values(array_unique(array_map(
    fn($p) => (string) $p['fecha'],
    array_filter($partidos, fn($p) => ($p['fase'] ?? 'grupos') !== 'grupos' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['fecha'] ?? '')))
)));
sort($diasFinales);
$fechaElegida = in_array((string) ($_GET['fecha'] ?? ''), $diasFinales, true) ? (string) $_GET['fecha'] : null;
$quedanJornadas = false;
foreach ($jornadas as $lista) {
    if (array_filter($lista, fn($p) => ($p['estado'] ?? '') === 'programado')) {
        $quedanJornadas = true;
        break;
    }
}
if ($fechaElegida === null && !isset($_GET['jornada']) && !$quedanJornadas) {
    foreach ($diasFinales as $dia) {
        if (array_filter($partidos, fn($p) => (string) $p['fecha'] === $dia && ($p['fase'] ?? 'grupos') !== 'grupos' && ($p['estado'] ?? '') === 'programado')) {
            $fechaElegida = $dia;
            break;
        }
    }
}
$encuentrosElegidos = $jornadas[$jornadaElegida] ?? [];
if ($fechaElegida !== null) {
    $encuentrosElegidos = array_values(array_filter($partidos, fn($p) => (string) $p['fecha'] === $fechaElegida && ($p['fase'] ?? 'grupos') !== 'grupos'));
    usort($encuentrosElegidos, fn($a, $b) => strcmp((string) $a['hora'], (string) $b['hora']));
    $jornadaElegida = null;
}
$etiquetaElegida = $fechaElegida !== null
    ? 'Fase final · ' . formatear_fecha_corta($fechaElegida)
    : 'Jornada ' . (int) $jornadaElegida;

// Deuda EXIGIBLE en esta jornada: solo multas de jornadas anteriores. La multa de la
// jornada 2 se paga antes de la 3 — en la hoja de la 2 ese jugador todavía está limpio,
// y marcarlo moroso retroactivamente en jornadas ya jugadas era falso. En un día de
// fase final: multas de los días anteriores.
$deudaPorJugador = $fechaElegida !== null
    ? sanciones_filtrar_vigentes_antes_de(sanciones_listar($torneo['id'], SANCION_PENDIENTE), $partidos, $fechaElegida)
    : sanciones_deuda_vigente_para_jornada($torneo['id'], $partidos, (int) $jornadaElegida);

// Jugadores en deuda agrupados por equipo, ya listos para pintar.
$morososPorEquipo = [];
foreach ($deudaPorJugador as $jugadorId => $info) {
    $jug = $jugadoresPorId[$jugadorId] ?? null;
    if ($jug === null) {
        continue;
    }
    $morososPorEquipo[(int) $jug['equipo_id']][] = [
        'jugador' => $jug,
        'total' => $info['total'],
        'cantidad' => $info['cantidad'],
    ];
}

// Encuentros de esa jornada, cada uno con los morosos de ambos equipos: es lo que se
// revisa antes del pitazo.
$encuentros = [];
foreach ($encuentrosElegidos as $p) {
    $local = (int) $p['equipo_local'];
    $visitante = (int) $p['equipo_visitante'];

    // Suspendidos POR ESE partido: se calcula partido por partido porque la ventana de
    // castigo depende del calendario de cada equipo.
    $suspendidos = disciplina_suspendidos_para_partido($torneo['id'], $p, $torneo, $partidos, $jugadoresPorId);
    $suspLocal = [];
    $suspVisitante = [];
    foreach ($suspendidos as $jugadorId => $info) {
        $jug = $jugadoresPorId[$jugadorId] ?? null;
        if ($jug === null) {
            continue;
        }
        $fila = ['jugador' => $jug, 'info' => $info];
        if ((int) $jug['equipo_id'] === $local) {
            $suspLocal[] = $fila;
        } elseif ((int) $jug['equipo_id'] === $visitante) {
            $suspVisitante[] = $fila;
        }
    }

    $encuentros[] = [
        'partido' => $p,
        'etapa' => partido_nombre_fase($p),
        'local' => $equiposPorId[$local] ?? null,
        'visitante' => $equiposPorId[$visitante] ?? null,
        'morosos_local' => $morososPorEquipo[$local] ?? [],
        'morosos_visitante' => $morososPorEquipo[$visitante] ?? [],
        'susp_local' => $suspLocal,
        'susp_visitante' => $suspVisitante,
    ];
}

$totalMorosos = count($deudaPorJugador);
$cobraMultas = torneo_cobra_multas($torneo);
$bloquea = torneo_bloquea_morosos($torneo);
$aplicaSuspensiones = torneo_aplica_suspensiones($torneo);
// La hoja tiene sentido si la copa controla multas O suspensiones (o ambas).
$hayControlDisciplinario = $cobraMultas || $aplicaSuspensiones;
$totalSuspendidos = 0;
foreach ($encuentros as $en) {
    $totalSuspendidos += count($en['susp_local']) + count($en['susp_visitante']);
}

$titulo_pagina = 'Solvencia de jugadores — ' . $torneo['nombre'];
$pagina_activa = 'solvencia'; // ya tiene entrada propia en el menú público

vista_publica('publico/solvencia', compact(
    'aplicaSuspensiones',
    'bloquea',
    'cobraMultas',
    'hayControlDisciplinario',
    'totalSuspendidos',
    'encuentros',
    'equiposPorId',
    'jornadaElegida',
    'jornadas',
    'diasFinales',
    'fechaElegida',
    'etiquetaElegida',
    'morososPorEquipo',
    'pagina_activa',
    'titulo_pagina',
    'torneo',
    'totalMorosos'
));
