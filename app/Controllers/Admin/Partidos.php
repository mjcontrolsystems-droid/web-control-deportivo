<?php
declare(strict_types=1);

auth_requerir();
$torneo = admin_requerir_torneo_activo();

// Esta pantalla mezcla tres niveles de riesgo, así que el permiso no es uno solo:
//   - ver la lista y entrar a un partido lo puede hacer hasta la mesa;
//   - crear, editar o borrar un encuentro suelto es de asistente para arriba;
//   - todo lo que rehace el calendario o arma el cuadro final es solo del dueño,
//     porque de un botón puede salir un torneo entero distinto al que ya se anunció.
requerir_permiso('partido_capturar');

const PARTIDOS_ACCIONES_DE_DUENO = ['generar_fixture', 'borrar_desde_jornada', 'correr_calendario', 'armar_cruces', 'elegir_clasifican', 'corregir_cruces'];
const PARTIDOS_ACCIONES_DE_ASISTENTE = ['guardar', 'eliminar', 'alternar_jugado', 'reordenar_jornada'];


// Propuesta de la siguiente ronda del cuadro (semis, cuartos, final, tercer lugar): los
// cruces y una fecha/hora/cancha sugeridas para cada uno. La usa la ventana "Armar …"
// para mostrar qué se va a crear y dejar cambiar fecha, hora y cancha antes de confirmar,
// y el POST para crear exactamente eso. Devuelve ['error' => …] si no se puede armar.
$proponerRonda = function (array $paso, int $clasifican) use ($torneo, &$equipos, &$partidos, &$equiposPorId): array {
    $avisos = [];
    if ($paso['origen'] === null) {
        // Primera ronda del cuadro: los clasificados salen de la tabla. En el formato
        // de grupos hay una tabla por grupo y el cruce es 1° de uno contra 2° de otro;
        // en liga con fase final hay una sola tabla y se usa la siembra clásica.
        $eventosTorneo = eventos_de_torneo($torneo['id']);
        // Un equipo retirado sigue en la tabla (lo que jugó cuenta), pero no clasifica:
        // su lugar lo toma el siguiente.
        $retirados = [];
        $sinRetirados = function (array $tabla) use (&$retirados): array {
            return array_values(array_filter($tabla, function ($fila) use (&$retirados) {
                if (!empty($fila['equipo']['retirado'])) {
                    $retirados[$fila['equipo']['id']] = $fila['equipo']['nombre'];
                    return false;
                }
                return true;
            }));
        };
        if (torneo_tiene_grupos($torneo)) {
            $resultado = grupos_cruces_eliminacion(
                array_map($sinRetirados, grupos_tablas($equipos, $partidos, $torneo, $eventosTorneo)),
                torneo_clasifican_por_grupo($torneo)
            );
        } else {
            $resultado = eliminacion_cruces_desde_tabla(
                $sinRetirados(calcular_tabla($equipos, $partidos, $torneo, $eventosTorneo)),
                $clasifican
            );
        }
        $faseDestino = $resultado['fase'];
        $cruces = $resultado['cruces'];
        $avisos = $resultado['avisos'];
        if (!empty($retirados)) {
            $avisos[] = 'No clasifica' . (count($retirados) === 1 ? ' ' : 'n ') . implode(', ', $retirados) . ' por estar retirado' . (count($retirados) === 1 ? '' : 's') . ' del torneo.';
        }
    } else {
        // Rondas siguientes: salen de la ronda anterior. El tercer lugar es el único
        // que se arma con los PERDEDORES.
        $resultadoRonda = eliminacion_resultado_ronda($partidos, $paso['origen'], $equiposPorId);
        $faseDestino = $paso['fase'];
        $labelOrigen = mb_strtolower(FASES_LABEL[$paso['origen']] ?? $paso['origen']);
        $cruces = $faseDestino === 'tercer_lugar'
            ? eliminacion_emparejar($resultadoRonda['perdedores'], 'Perdedores de ' . $labelOrigen)
            : eliminacion_emparejar($resultadoRonda['ganadores'], 'Ganadores de ' . $labelOrigen);
    }

    if (empty($cruces)) {
        return ['error' => 'No se pudieron armar los cruces. ' . (implode(' ', $avisos) ?: 'Revisa que haya suficientes equipos con partidos jugados.')];
    }

    // Si ya existen encuentros de esa fase se detiene: rearmarlos borraría fichas.
    $yaExisten = array_values(array_filter($partidos, fn($p) => ($p['fase'] ?? '') === $faseDestino));
    if (!empty($yaExisten)) {
        return ['error' => 'Ya hay ' . count($yaExisten) . ' encuentros de ' . mb_strtolower(FASES_LABEL[$faseDestino] ?? $faseDestino) . '. Bórralos primero si quieres rearmar esa ronda.'];
    }

    // Sugerencia: el fin de semana siguiente al último encuentro que ya existe, repartidos
    // con el mismo criterio que la temporada regular (días de juego, horas y canchas).
    $ultima = '';
    foreach ($partidos as $p) {
        $ultima = max($ultima, (string) ($p['fecha'] ?? ''));
    }
    $tsCruces = strtotime('+1 day', (int) (strtotime($ultima ?: date('Y-m-d')) ?: time()));
    $fechaCruces = date('Y-m-d', $tsCruces !== false ? $tsCruces : time());
    $ubicados = array_values(calendario_ubicar_cruces(
        $cruces,
        $partidos,
        calendario_config_del_torneo($torneo, $partidos),
        $fechaCruces
    ));

    return [
        'fase' => $faseDestino,
        'cruces' => $cruces,
        'avisos' => $avisos,
        'ubicados' => $ubicados,
        // Quién juega contra quién, en orden: si cambia, la ventana estaba desactualizada.
        'firma' => implode(',', array_map(fn($u) => (int) $u['cruce']['local']['id'] . '-' . (int) $u['cruce']['visitante']['id'], $ubicados)),
    ];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accionPost = (string) ($_POST['accion'] ?? '');
    if (in_array($accionPost, PARTIDOS_ACCIONES_DE_DUENO, true)) {
        requerir_permiso('calendario');
    } elseif (in_array($accionPost, PARTIDOS_ACCIONES_DE_ASISTENTE, true)) {
        requerir_permiso('partidos_editar');
    }
}
if (in_array($_GET['accion'] ?? '', ['generar', 'nuevo', 'editar'], true)) {
    requerir_permiso(($_GET['accion'] ?? '') === 'generar' ? 'calendario' : 'partidos_editar');
}

$equipos = equipos_listar($torneo['id']);
$partidos = partidos_listar($torneo['id']);
$equiposPorId = [];
foreach ($equipos as $eq) { $equiposPorId[$eq['id']] = $eq; }

$accion = $_GET['accion'] ?? 'lista';

// Vista de la lista de encuentros: por jornadas (como siempre) o en calendario mensual.
// La elección se recuerda en la sesión para no tener que cambiarla en cada visita.
$vistaPedida = (string) ($_GET['vista'] ?? '');
if (in_array($vistaPedida, ['lista', 'calendario'], true)) {
    $_SESSION['vista_encuentros'] = $vistaPedida;
}
$vistaEncuentros = ($_SESSION['vista_encuentros'] ?? 'lista') === 'calendario' ? 'calendario' : 'lista';
$hoyLocal = date('Y-m-d');
$calendarioMes = $vistaEncuentros === 'calendario'
    ? calendario_mes_cuadricula(calendario_mes_valido($_GET['mes'] ?? null, $hoyLocal), $partidos, $hoyLocal)
    : null;
// Programar desde un día vacío del calendario: la fecha llega lista en el formulario.
$fechaSugerida = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['fecha'] ?? '')) && strtotime((string) $_GET['fecha']) !== false
    ? (string) $_GET['fecha']
    : '';
$idEditar = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$partidoEditar = $idEditar ? db_buscar_por_id($partidos, $idEditar) : null;
$errores = [];

// En formato liga no hay eliminación directa: la única "fase" posible es la temporada
// regular, así que ni el formulario ni las pestañas ofrecen otra cosa.
$esLiga = torneo_es_liga($torneo);
// Las fases que se están jugando: si al armar el cuadro se eligió otro tamaño (8 → cuartos),
// esa ronda también aparece aunque no estuviera en la configuración de la copa.
// Más "Partidos de ubicación" (5.º al 8.º, etc.), que no tocan la tabla ni el cuadro.
$fasesTorneo = fases_con_ubicacion(eliminacion_fases_en_juego($torneo, $partidos), $partidos, !$esLiga);
$fasesValidas = array_merge(['grupos'], $fasesTorneo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validar();

    if (($_POST['accion'] ?? '') === 'eliminar') {
        $id = (int) $_POST['id'];
        $partidos = array_values(array_filter($partidos, fn($p) => $p['id'] !== $id));
        partidos_guardar_todos($partidos, $torneo['id']);
        db_guardar_eventos_partido($torneo['id'], $id, []);
        bitacora_registrar('partido_eliminado', 'Encuentro #' . $id . ' eliminado con todos sus eventos', $torneo['id']);
        redirigir_con_mensaje(url('admin/partidos.php'), 'success', 'Encuentro eliminado correctamente.');
    }

    // Interruptor rápido en la tarjeta del encuentro: alternar jugado/programado sin
    // abrir el formulario completo. Al marcarlo como jugado el marcador se toma de los
    // goles registrados en Eventos (queda 0-0 si no hay goles), no se captura a mano.
    if (($_POST['accion'] ?? '') === 'alternar_jugado') {
        $id = (int) $_POST['id'];
        $partidoActual = db_buscar_por_id($partidos, $id);
        if ($partidoActual === null) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Encuentro no encontrado.');
        }

        if ($partidoActual['estado'] === 'jugado') {
            foreach ($partidos as &$p) {
                if ($p['id'] === $id) {
                    $p['estado'] = 'programado';
                }
            }
            unset($p);
            partidos_guardar_todos($partidos, $torneo['id']);
            bitacora_registrar('partido_reabierto', 'Encuentro #' . $id . ' reabierto para corrección de resultado', $torneo['id']);
            // ?ir=<id>: la lista vuelve a abrirse en ESTE encuentro y no en el principio.
            redirigir_con_mensaje(url('admin/partidos.php?ir=' . $id), 'success', 'Encuentro reabierto para corrección. Márcalo como jugado de nuevo cuando termines.');
        }

        // El marcador se toma de los goles registrados en Eventos (fuente de verdad). Si
        // no hay goles queda 0-0, salvo que la copa no permita empates. Se conserva un
        // marcador histórico si ya estaba capturado y todavía no hay goles que lo sustituyan.
        // Voleibol: el resultado son los sets; sin un ganador por sets no se cierra.
        if (es_voleibol($torneo['deporte'] ?? null) && ($errorSets = voleibol_error_al_cerrar($partidoActual, $torneo)) !== '') {
            redirigir_con_mensaje(url('admin/partido_eventos.php?partido_id=' . $id), 'error', $errorSets);
        }
        [$mLocal, $mVisit] = marcador_jugado_desde_eventos($torneo['id'], $partidoActual, $torneo['deporte'] ?? null);
        if ($mLocal === $mVisit && !partido_empate_permitido($torneo, $partidoActual)) {
            redirigir_con_mensaje(url('admin/partido_eventos.php?partido_id=' . $id), 'error', 'Esta copa no permite empates: registra los ' . mb_strtolower(etiqueta_anotaciones($torneo['deporte'] ?? null)) . ' en Eventos para definir un ganador antes de marcar el encuentro como jugado.');
        }

        foreach ($partidos as &$p) {
            if ($p['id'] === $id) {
                $p['estado'] = 'jugado';
                $p['marcador_local'] = $mLocal;
                $p['marcador_visitante'] = $mVisit;
            }
        }
        unset($p);
        partidos_guardar_todos($partidos, $torneo['id']);
        bitacora_registrar('partido_jugado', "Encuentro #{$id} en firme con marcador {$mLocal}-{$mVisit}", $torneo['id']);
        redirigir_con_mensaje(url('admin/partidos.php?ir=' . $id), 'success', 'Encuentro marcado como jugado. El resultado queda en firme.');
    }

    // Ordenar los horarios de una jornada arrastrando las tarjetas (o con las flechas).
    // Del navegador solo se toma el ORDEN; las horas se recalculan aquí con el arranque y
    // el intervalo de cada día (ver calendario_reordenar_jornada). Los días con partidos
    // jugados no se tocan.
    if (($_POST['accion'] ?? '') === 'reordenar_jornada') {
        $numJornada = (int) ($_POST['jornada'] ?? 0);
        $listaJornada = partidos_por_jornada($partidos)[$numJornada] ?? [];
        if ($numJornada < 1 || $listaJornada === []) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Esa jornada no existe.');
        }
        $resultado = calendario_reordenar_jornada(
            $listaJornada,
            $_POST['orden'] ?? null,
            calendario_config_del_torneo($torneo, $partidos)
        );
        $volverA = url('admin/partidos.php?ir=' . (int) $listaJornada[0]['id']);
        if ($resultado['error'] !== '') {
            redirigir_con_mensaje($volverA, 'error', $resultado['error']);
        }
        if ($resultado['cambios'] === []) {
            redirigir_con_mensaje($volverA, 'success', 'El orden quedó igual: no hubo nada que cambiar.');
        }
        foreach ($partidos as &$p) {
            if (isset($resultado['cambios'][(int) $p['id']])) {
                $p = array_merge($p, $resultado['cambios'][(int) $p['id']]);
            }
        }
        unset($p);
        partidos_guardar_todos($partidos, $torneo['id']);
        $detalle = [];
        foreach ($resultado['cambios'] as $id => $c) {
            $detalle[] = "#{$id} {$c['fecha']} {$c['hora']}";
        }
        bitacora_registrar('jornada_reordenada', "Jornada {$numJornada}: " . implode(', ', $detalle), $torneo['id']);
        $n = count($resultado['cambios']);
        redirigir_con_mensaje($volverA, 'success', "Listo: jornada {$numJornada} reordenada, {$n} encuentro" . ($n === 1 ? '' : 's') . ' con nueva hora.');
    }

    // Armar los cruces de eliminación con los clasificados de cada grupo. Se cruza el
    // primero de un grupo con el segundo de otro, y los dos clasificados de un mismo grupo
    // caen en mitades opuestas del cuadro: así no se reencuentran hasta la final.
    // "Clasifican 2/4/8/16" se guarda en cuanto se elige, antes de armar el cuadro: así la
    // zona de playoffs de la tabla pública, las pestañas y el título ya muestran el cuadro
    // decidido. Se guarda como las fases de la copa (8 → cuartos, semifinal, final).
    if (($_POST['accion'] ?? '') === 'elegir_clasifican') {
        $cuantos = (int) ($_POST['clasifican'] ?? 0);
        if (!in_array($cuantos, [2, 4, 8, 16], true) || torneo_es_liga($torneo) || torneo_tiene_grupos($torneo)) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Esa cantidad de clasificados no es válida para esta competencia.');
        }
        if (eliminacion_primera_ronda_creada($partidos) !== null) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'El cuadro ya está armado: para cambiar cuántos clasifican borra primero esos encuentros.');
        }
        $desde = (int) array_search(grupos_fase_para_cantidad($cuantos), FASES_PLAYOFF_CATALOGO, true);
        $conTercero = $cuantos >= 4 && in_array('tercer_lugar', torneo_fases_playoff($torneo), true);
        $nuevasFases = array_values(array_filter(
            array_slice(FASES_PLAYOFF_CATALOGO, $desde),
            fn($f) => $f !== 'tercer_lugar' || $conTercero
        ));
        torneos_guardar(['id' => (int) $torneo['id'], 'fases_playoff' => $nuevasFases]);
        bitacora_registrar('clasifican_elegido', "Clasifican los primeros {$cuantos} a la fase final", $torneo['id']);
        redirigir_con_mensaje(url('admin/partidos.php'), 'success', "Listo: clasifican los primeros {$cuantos}. La tabla pública ya marca esa zona de playoffs.");
    }

    if (($_POST['accion'] ?? '') === 'armar_cruces') {
        $paso = eliminacion_siguiente_paso($torneo, $partidos, $equiposPorId);

        if ($paso['fase'] === null) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', $paso['motivo'] ?: 'No hay ninguna ronda por armar.');
        }
        // "Faltan partidos por jugar" se puede saltar a conciencia (el organizador ya sabe
        // que las posiciones pueden cambiar). Un EMPATE en eliminación no: sin ganador no
        // hay a quién poner en la ronda siguiente, así que ahí no hay bypass que valga.
        $hayEmpateSinDefinir = str_contains($paso['motivo'], 'empatados');
        if (!$paso['listo'] && (empty($_POST['aun_faltan']) || $hayEmpateSinDefinir)) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', $paso['motivo']);
        }

        $propuesta = $proponerRonda($paso, (int) ($_POST['clasifican'] ?? 4));
        if (isset($propuesta['error'])) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', $propuesta['error']);
        }
        $faseDestino = $propuesta['fase'];
        $cruces = $propuesta['cruces'];
        $avisos = $propuesta['avisos'];
        $ubicados = $propuesta['ubicados'];

        // Lo que el organizador eligió en la ventana "Armar …": fecha, hora y cancha de
        // cada partido, y si se invierte local/visitante. La firma asegura que los cruces
        // son los mismos que vio (si alguien cargó un resultado entretanto, se rechaza).
        if (isset($_POST['cruce_fecha']) && is_array($_POST['cruce_fecha'])) {
            if ((string) ($_POST['firma_cruces'] ?? '') !== $propuesta['firma']) {
                redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Los cruces cambiaron mientras tenías la ventana abierta (se cargó o corrigió un resultado). Vuelve a abrir "Armar" y revísalos.');
            }
            foreach ($ubicados as $i => &$u) {
                $fechaElegida = (string) ($_POST['cruce_fecha'][$i] ?? '');
                $horaElegida = (string) ($_POST['cruce_hora'][$i] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaElegida) || strtotime($fechaElegida) === false) {
                    redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Revisa la fecha del partido ' . ($i + 1) . '.');
                }
                if ($horaElegida !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $horaElegida)) {
                    redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Revisa la hora del partido ' . ($i + 1) . '.');
                }
                $u['fecha'] = $fechaElegida;
                $u['hora'] = $horaElegida;
                $u['cancha'] = mb_substr(trim((string) ($_POST['cruce_cancha'][$i] ?? '')), 0, 80);
                if (!empty($_POST['cruce_invertir'][$i])) {
                    [$u['cruce']['local'], $u['cruce']['visitante']] = [$u['cruce']['visitante'], $u['cruce']['local']];
                }
            }
            unset($u);
            // Ordenados por fecha y hora, como se van a jugar.
            usort($ubicados, fn($a, $b) => strcmp($a['fecha'] . ' ' . $a['hora'], $b['fecha'] . ' ' . $b['hora']));
        }

        // La jornada sigue la numeración de la copa en vez de volver a 1.
        $jornadaCruces = 1;
        foreach ($partidos as $p) {
            $jornadaCruces = max($jornadaCruces, (int) ($p['jornada'] ?? 0) + 1);
        }

        $siguienteId = partido_nuevo_id();
        foreach ($ubicados as $u) {
            $fila = eliminacion_fila_partido(
                $siguienteId++,
                $u['cruce']['local'],
                $u['cruce']['visitante'],
                $faseDestino,
                $u['fecha'],
                $u['cruce']['etiqueta']
            );
            $fila['hora'] = $u['hora'];
            $fila['cancha'] = $u['cancha'];
            $fila['jornada'] = $jornadaCruces;
            $partidos[] = $fila;
        }

        partidos_guardar_todos($partidos, $torneo['id']);
        $nombreFase = FASES_LABEL[$faseDestino] ?? $faseDestino;
        bitacora_registrar('cruces_armados', count($cruces) . ' encuentros de ' . $nombreFase . ' armados' . ($paso['origen'] ? ' desde ' . $paso['origen'] : ' desde la tabla'), $torneo['id']);

        // Se listan las fechas de verdad: con varios días de juego una ronda se reparte
        // entre ellos, y decir una sola fecha sería mentira.
        $fechasUsadas = array_values(array_unique(array_map(fn($u) => $u['fecha'], $ubicados)));
        sort($fechasUsadas);
        $conHora = !empty($ubicados) && ($ubicados[0]['hora'] ?? '') !== '';

        $aviso = count($ubicados) . (count($ubicados) === 1 ? ' encuentro de ' : ' encuentros de ') . mb_strtolower($nombreFase) . ' ' . (count($ubicados) === 1 ? 'creado' : 'creados') . ' para el '
            . implode(' y el ', array_map('formatear_fecha_corta', $fechasUsadas)) . '.'
            . ($conHora ? ' Ya llevan día, hora y cancha; revísalos por si quieres moverlos.' : ' Ajústales día, hora y cancha.');
        if (!empty($avisos)) {
            $aviso .= ' ' . implode(' ', $avisos);
        }
        redirigir_con_mensaje(url('admin/partidos.php'), 'success', $aviso);
    }

    // Corregir una ronda que quedó con un equipo equivocado (se corrigió un resultado de
    // la ronda anterior después de armarla). Solo cambia el equipo en los encuentros que
    // NO se han jugado; fecha, hora, cancha y lado (local/visitante) se conservan.
    if (($_POST['accion'] ?? '') === 'corregir_cruces') {
        $faseCorregir = (string) ($_POST['fase'] ?? '');
        $pendientes = array_values(array_filter(
            eliminacion_cruces_desactualizados($torneo, $partidos, $equiposPorId),
            fn($r) => $r['fase'] === $faseCorregir
        ));
        if (empty($pendientes)) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'warning', 'Esa ronda ya está al día: no hay nada que corregir.');
        }
        $hechos = [];
        $saltados = [];
        foreach ($pendientes[0]['cambios'] as $cambio) {
            if ($cambio['jugado']) {
                $saltados[] = $cambio['sale']['nombre'];
                continue;
            }
            foreach ($partidos as &$p) {
                if ((int) $p['id'] !== $cambio['partido_id']) {
                    continue;
                }
                foreach (['equipo_local', 'equipo_visitante'] as $lado) {
                    if ((int) $p[$lado] === (int) $cambio['sale']['id']) {
                        $p[$lado] = (int) $cambio['entra']['id'];
                    }
                }
            }
            unset($p);
            $hechos[] = $cambio['sale']['nombre'] . ' → ' . $cambio['entra']['nombre'];
        }
        $nombreFase = FASES_LABEL[$faseCorregir] ?? $faseCorregir;
        if (!empty($hechos)) {
            partidos_guardar_todos($partidos, $torneo['id']);
            bitacora_registrar('cruces_corregidos', $nombreFase . ': ' . implode(', ', $hechos), $torneo['id']);
        }
        $mensaje = !empty($hechos) ? $nombreFase . ' corregida: ' . implode(', ', $hechos) . '.' : '';
        if (!empty($saltados)) {
            $mensaje .= ' No se tocó el encuentro de ' . implode(', ', $saltados) . ' porque ya se jugó: revísalo a mano.';
        }
        redirigir_con_mensaje(url('admin/partidos.php'), empty($hechos) ? 'warning' : 'success', trim($mensaje));
    }

    // Borrar de una jornada en adelante, conservando lo anterior.
    //
    // Hace falta cuando hay que rehacer el calendario pero las primeras jornadas ya se
    // publicaron a los equipos: "reemplazar" borra todo y obligaría a volver a capturar a
    // mano lo que ya estaba avisado. Con esto se borra solo la parte generada y después se
    // vuelve a generar con la opción de continuar.
    if (($_POST['accion'] ?? '') === 'borrar_desde_jornada') {
        $desde = (int) ($_POST['jornada'] ?? 0);
        if ($desde < 1) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Indica desde qué jornada hay que borrar.');
        }

        $aBorrar = array_values(array_filter(
            $partidos,
            fn($p) => ($p['fase'] ?? 'grupos') === 'grupos' && (int) ($p['jornada'] ?? 0) >= $desde
        ));

        // Un encuentro jugado o con ficha cargada es historia del torneo: no se borra de
        // un clic. Se avisa y el organizador decide qué hacer con él.
        $jugados = array_values(array_filter($aBorrar, fn($p) => ($p['estado'] ?? '') === 'jugado'));
        if (!empty($jugados)) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'No se borró nada: hay ' . count($jugados) . ' encuentro(s) ya jugados desde la jornada ' . $desde . '. Reábrelos o bórralos uno por uno si de verdad quieres rehacer esa parte.');
        }
        $conFicha = [];
        foreach ($aBorrar as $p) {
            if (!empty(db_leer_eventos_partido($torneo['id'], (int) $p['id']))) {
                $conFicha[] = (int) $p['id'];
            }
        }
        if (!empty($conFicha)) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'No se borró nada: hay ' . count($conFicha) . ' encuentro(s) con eventos cargados en su ficha desde la jornada ' . $desde . '.');
        }

        if (empty($aBorrar)) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'No hay encuentros desde la jornada ' . $desde . '.');
        }

        $ids = array_map(fn($p) => (int) $p['id'], $aBorrar);
        $partidos = array_values(array_filter($partidos, fn($p) => !in_array((int) $p['id'], $ids, true)));
        partidos_guardar_todos($partidos, $torneo['id']);
        foreach ($ids as $idBorrado) {
            db_guardar_eventos_partido($torneo['id'], $idBorrado, []);
        }

        bitacora_registrar('calendario_borrado_parcial', count($ids) . ' encuentros borrados desde la jornada ' . $desde, $torneo['id']);
        redirigir_con_mensaje(url('admin/partidos.php'), 'success', 'Se borraron ' . count($ids) . ' encuentros desde la jornada ' . $desde . '. Lo anterior quedó intacto: ahora puedes generar de nuevo con la opción de conservar lo que ya existe.');
    }

    // Correr el calendario a partir de una jornada. Cuando un fin de semana se cae (un
    // feriado que se confirmó tarde, una cancha que no prestaron), no sirve mover ese
    // partido solo: hay que empujar esa jornada y TODAS las siguientes, o se le encima a
    // la que venía atrás. Los encuentros ya jugados no se tocan nunca.
    if (($_POST['accion'] ?? '') === 'correr_calendario') {
        $desdeJornada = (int) ($_POST['jornada'] ?? 0);
        $semanas = (int) ($_POST['semanas'] ?? 1);

        if ($desdeJornada < 1) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Indica desde qué jornada hay que correr el calendario.');
        }
        if ($semanas === 0 || $semanas < -20 || $semanas > 20) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'Se puede correr entre 1 y 20 semanas, hacia adelante o hacia atrás.');
        }

        $dias = $semanas * 7;
        $movidos = 0;
        $respetados = 0;

        foreach ($partidos as &$p) {
            if (($p['fase'] ?? 'grupos') !== 'grupos' || (int) ($p['jornada'] ?? 0) < $desdeJornada) {
                continue;
            }
            // Un encuentro ya jugado es historia: cambiarle la fecha falsearía el registro
            // de cuándo se disputó y descuadraría las suspensiones, que se calculan por
            // orden de partidos.
            if (($p['estado'] ?? '') === 'jugado') {
                $respetados++;
                continue;
            }
            $ts = strtotime((string) ($p['fecha'] ?? ''));
            if ($ts === false) {
                continue;
            }
            // En días y no sumando segundos, para que un cambio de horario no corra la fecha.
            $nuevo = strtotime(($dias >= 0 ? '+' : '-') . abs($dias) . ' days', $ts);
            if ($nuevo === false) {
                continue;
            }
            $p['fecha'] = date('Y-m-d', $nuevo);
            $movidos++;
        }
        unset($p);

        if ($movidos === 0) {
            redirigir_con_mensaje(url('admin/partidos.php'), 'error', 'No había encuentros por mover desde la jornada ' . $desdeJornada . '.');
        }

        partidos_guardar_todos($partidos, $torneo['id']);
        $texto = abs($semanas) === 1 ? 'una semana' : abs($semanas) . ' semanas';
        $sentido = $semanas > 0 ? 'adelante' : 'atrás';
        bitacora_registrar('calendario_corrido', "Calendario corrido {$texto} hacia {$sentido} desde la jornada {$desdeJornada}: {$movidos} encuentros", $torneo['id']);

        $aviso = "Se corrieron {$movidos} encuentros {$texto} hacia {$sentido}, desde la jornada {$desdeJornada}.";
        if ($respetados > 0) {
            $aviso .= " {$respetados} ya estaban jugados y no se tocaron.";
        }
        redirigir_con_mensaje(url('admin/partidos.php'), 'success', $aviso);
    }

    // Generador automático del calendario de temporada regular (todos contra todos, una o
    // dos vueltas). Sustituye el trabajo de programar los encuentros uno por uno: con 10
    // equipos son 45 partidos a una vuelta y 90 a ida y vuelta.
    if (($_POST['accion'] ?? '') === 'generar_fixture') {
        $urlGenerar = url('admin/partidos.php?accion=generar');
        $equipoIds = array_map(fn($eq) => (int) $eq['id'], $equipos);

        if (count($equipoIds) < 2) {
            redirigir_con_mensaje($urlGenerar, 'error', 'Necesitas al menos 2 equipos cargados para generar el calendario.');
        }

        $vueltasGenerar = ((int) ($_POST['vueltas'] ?? 1)) === 2 ? 2 : 1;
        $fechaInicio = (string) ($_POST['fecha_inicio'] ?? '');
        $soloPrevia = !empty($_POST['solo_previa']);
        // Qué hacer con los encuentros que ya existen. "Continuar" es lo que hace falta
        // cuando la primera jornada ya se publicó a los equipos: rehacer el calendario
        // cambiaría partidos ya avisados. Por eso viene marcado por defecto.
        $queHacer = (string) ($_POST['que_hacer'] ?? 'continuar');
        $reemplazar = $queHacer === 'reemplazar';
        $continuar = $queHacer === 'continuar';

        // --- Días de juego ---
        // El calendario se arma desde la realidad de la cancha: qué días se juega y cuántos
        // partidos caben en cada uno. De ahí salen las jornadas, no al revés.
        $diasConfig = [];
        foreach ((array) ($_POST['dia_activo'] ?? []) as $w) {
            $w = (int) $w;
            if (!array_key_exists($w, CALENDARIO_DIAS)) {
                continue;
            }
            $cupoDia = max(0, min(40, (int) ($_POST['dia_partidos'][$w] ?? 0)));
            if ($cupoDia < 1) {
                continue;
            }
            $diasConfig[] = [
                'dia' => $w,
                'partidos' => $cupoDia,
                'hora' => (string) ($_POST['dia_hora'][$w] ?? '09:00'),
                'intervalo' => max(0, min(480, (int) ($_POST['dia_intervalo'][$w] ?? 90))),
            ];
        }

        // Una casilla por cancha (tantas como "Cantidad de canchas"); ver calendario.php.
        $canchas = calendario_canchas_desde_formulario($_POST);

        // Fechas que no se juegan (feriados, fines de semana todavía sin confirmar). Se
        // aceptan separadas por coma o por salto de línea, que es como se pegan de un chat.
        $excluidas = [];
        foreach (preg_split('/[\s,;]+/', (string) ($_POST['fechas_excluidas'] ?? '')) ?: [] as $f) {
            $f = trim($f);
            if ($f === '') {
                continue;
            }
            $ts = strtotime($f);
            if ($ts === false) {
                redirigir_con_mensaje($urlGenerar, 'error', "No entendí la fecha excluida \"{$f}\". Usa el formato 2026-10-31.");
            }
            $excluidas[] = date('Y-m-d', $ts);
        }

        $tsInicio = strtotime($fechaInicio);
        if ($fechaInicio === '' || $tsInicio === false) {
            redirigir_con_mensaje($urlGenerar, 'error', 'Indica la fecha del primer día de juego.');
        }
        if (empty($diasConfig)) {
            redirigir_con_mensaje($urlGenerar, 'error', 'Marca al menos un día de juego e indica cuántos partidos caben ese día.');
        }

        // El primer día de juego tiene que caer en uno de los días marcados: si no, todo el
        // calendario nace corrido y el organizador no entiende por qué.
        $diasMarcados = array_column($diasConfig, 'dia');
        if (!in_array((int) date('w', $tsInicio), $diasMarcados, true)) {
            $nombres = array_map(fn($d) => CALENDARIO_DIAS[$d], $diasMarcados);
            redirigir_con_mensaje($urlGenerar, 'error', 'La fecha de inicio (' . CALENDARIO_DIAS[(int) date('w', $tsInicio)] . ') no es ninguno de los días que marcaste: ' . implode(', ', $nombres) . '.');
        }

        // Los encuentros de temporada regular que ya existen. Los de eliminación directa
        // no se tocan nunca: el generador solo arma la fase de grupos/liga.
        $regularesExistentes = array_values(array_filter($partidos, fn($p) => ($p['fase'] ?? 'grupos') === 'grupos'));

        if (!empty($regularesExistentes) && !$reemplazar && !$continuar && !$soloPrevia) {
            redirigir_con_mensaje($urlGenerar, 'error', 'Ya hay ' . count($regularesExistentes) . ' encuentros de temporada regular programados. Marca la casilla de reemplazar si quieres rehacer el calendario desde cero.');
        }

        if ($reemplazar && !$soloPrevia) {
            // Red de seguridad: un encuentro ya jugado o con ficha cargada es historia del
            // torneo. Antes de borrar nada se exige que el organizador lo resuelva a mano,
            // en vez de destruir resultados en firme con un clic.
            $jugados = array_values(array_filter($regularesExistentes, fn($p) => ($p['estado'] ?? '') === 'jugado'));
            if (!empty($jugados)) {
                redirigir_con_mensaje($urlGenerar, 'error', 'No se puede rehacer el calendario: hay ' . count($jugados) . ' encuentro(s) ya marcados como jugados. Reábrelos o elimínalos primero si de verdad quieres empezar de nuevo.');
            }
            $conFicha = [];
            foreach ($regularesExistentes as $p) {
                if (!empty(db_leer_eventos_partido($torneo['id'], (int) $p['id']))) {
                    $conFicha[] = (int) $p['id'];
                }
            }
            if (!empty($conFicha)) {
                redirigir_con_mensaje($urlGenerar, 'error', 'No se puede rehacer el calendario: hay ' . count($conFicha) . ' encuentro(s) con eventos ya cargados en su ficha. Bórralos uno por uno si quieres empezar de nuevo.');
            }
        }

        // La semilla del sorteo viaja en el formulario: así la vista previa que el
        // organizador aprueba es EXACTAMENTE el calendario que se crea después, y no otro
        // sorteo distinto. Si le da a "sortear de nuevo" se genera otra.
        $semilla = (int) ($_POST['semilla'] ?? 0);
        if ($semilla < 1) {
            $semilla = random_int(1, 999999);
        }

        // En el formato de grupos, cada equipo solo juega contra los de su grupo: el
        // fixture no es el todos contra todos general sino la unión de los de cada grupo.
        $rondasPrearmadas = null;
        if (torneo_tiene_grupos($torneo)) {
            $sinGrupo = array_values(array_filter($equipos, fn($e) => trim((string) ($e['grupo'] ?? '')) === ''));
            if (!empty($sinGrupo)) {
                redirigir_con_mensaje($urlGenerar, 'error', 'Hay ' . count($sinGrupo) . ' equipo(s) sin grupo asignado. Sortea los grupos desde la pantalla de Equipos antes de generar el calendario.');
            }
            $rondasPrearmadas = grupos_rondas($equipos, torneo_num_grupos($torneo), $vueltasGenerar);
            if (empty($rondasPrearmadas)) {
                redirigir_con_mensaje($urlGenerar, 'error', 'No se pudo armar la fase de grupos: revisa que cada grupo tenga al menos 2 equipos.');
            }
        }

        // Al continuar, los cruces ya programados se sacan del fixture y la numeración de
        // jornadas arranca donde va, para no repetir partidos ni volver a la jornada 1.
        // El historial además lleva la hora, para seguir repartiendo turnos y localías
        // tomando en cuenta a quién ya le tocó qué en lo que está publicado.
        $yaProgramados = [];
        $historial = [];
        $jornadaInicial = 0;
        if ($continuar) {
            foreach ($regularesExistentes as $p) {
                $yaProgramados[] = [(int) $p['equipo_local'], (int) $p['equipo_visitante']];
                $historial[] = [
                    'local' => (int) $p['equipo_local'],
                    'visitante' => (int) $p['equipo_visitante'],
                    'hora' => (string) ($p['hora'] ?? ''),
                    'jornada' => (int) ($p['jornada'] ?? 0),
                ];
                $jornadaInicial = max($jornadaInicial, (int) ($p['jornada'] ?? 0));
            }
        }

        // --- Que la temporada aterrice en la fecha de la final ---
        //
        // La fecha_fin de la copa es el día de la final. Antes de generar se comprueba
        // con números si los partidos caben en los fines de semana que quedan hasta ahí
        // (descontando los que ocupan los playoffs). Si no caben se corta AQUÍ, diciendo
        // cuántos hacen falta, en vez de generar un calendario que se pasa de la fecha y
        // que el organizador descubriría partido por partido.
        $fechaFinLiga = trim((string) ($torneo['fecha_fin'] ?? ''));
        $bloquesPlayoffs = 0;
        if ($fechaFinLiga !== '') {
            $bloquesPlayoffs = calendario_bloques_playoffs($torneo, $diasConfig, $excluidas);
            $totalPartidos = calendario_contar_partidos($equipoIds, $vueltasGenerar, $rondasPrearmadas, $yaProgramados);
            $cupoFinDeSemana = array_sum(array_map(fn($d) => max(0, (int) ($d['partidos'] ?? 0)), $diasConfig));
            $bloquesHastaFinal = calendario_bloques_hasta(
                $fechaInicio,
                array_map(fn($d) => (int) ($d['dia'] ?? 0), $diasConfig),
                $fechaFinLiga,
                $excluidas
            );
            $jornadasDisponibles = $bloquesHastaFinal - $bloquesPlayoffs;

            if ($totalPartidos > 0 && ($jornadasDisponibles < 1 || $totalPartidos > $jornadasDisponibles * max(1, $cupoFinDeSemana))) {
                $necesarios = $jornadasDisponibles >= 1 ? (int) ceil($totalPartidos / $jornadasDisponibles) : 0;
                redirigir_con_mensaje($urlGenerar, 'error',
                    "No alcanzan los fines de semana: hay {$totalPartidos} partidos por programar y solo "
                    . max(0, $jornadasDisponibles) . " fines de semana antes de los playoffs, que terminan el "
                    . formatear_fecha_corta($fechaFinLiga) . '.'
                    . ($necesarios > 0
                        ? " Harían falta {$necesarios} partidos por fin de semana (ahora caben {$cupoFinDeSemana})."
                        : ' Mueve la fecha de cierre de la liga o la fecha de inicio.')
                );
            }
        }

        $calendarioGenerado = calendario_generar($equipoIds, [
            'vueltas' => $vueltasGenerar,
            'dias' => $diasConfig,
            'canchas' => $canchas,
            'fecha_inicio' => $fechaInicio,
            'excluidas' => $excluidas,
            'semilla' => $semilla,
            'rondas' => $rondasPrearmadas,
            'ya_programados' => $yaProgramados,
            'historial' => $historial,
            'jornada_inicial' => $jornadaInicial,
            'fecha_fin' => $fechaFinLiga,
            'bloques_playoffs' => $bloquesPlayoffs,
        ]);

        if (empty($calendarioGenerado)) {
            redirigir_con_mensaje($urlGenerar, 'error', 'No se pudo armar el calendario con esos equipos y esos días. Revisa que los cupos por día sean mayores que cero.');
        }

        // --- Vista previa: se muestra la tabla y no se toca la base ---
        if ($soloPrevia) {
            $previa = calendario_resumen($calendarioGenerado, $equiposPorId);
            $previa['semilla'] = $semilla;
            // '' = la copa no tiene fecha de cierre (la vista lo advierte). Con valor, la
            // vista COMPRUEBA contra la última fecha real de la previa — el letrero verde
            // llegó a decir "cierra el 13" con la final pintada el 19 dos renglones más
            // arriba, porque afirmaba la intención sin mirar el resultado.
            $previa['fecha_final'] = $fechaFinLiga;
            $previa['playoffs'] = calendario_previa_playoffs($torneo, $calendarioGenerado, $diasConfig, $excluidas);

            // La última fecha REAL de todo lo que se ve en la previa: la final si hay
            // playoffs, o la última jornada si es liga pura.
            $ultimaReal = '';
            foreach ($calendarioGenerado as $jor) {
                foreach ($jor['dias'] as $d) {
                    $ultimaReal = max($ultimaReal, (string) $d['fecha']);
                }
            }
            foreach ($previa['playoffs'] as $pf) {
                $ultimaReal = max($ultimaReal, (string) ($pf['hasta'] ?? ''));
            }
            $previa['fecha_final_real'] = $ultimaReal;

            $accion = 'generar';
            $datosPrevios = $_POST;
        } else {
            // Al continuar NO se borra nada: los encuentros existentes se quedan como están.
            if ($reemplazar && !$continuar) {
                // No hace falta limpiar fichas: la validación de arriba ya garantizó que
                // ninguno de los encuentros que se van tiene eventos cargados.
                $partidos = array_values(array_filter($partidos, fn($p) => ($p['fase'] ?? 'grupos') !== 'grupos'));
            }

            $siguienteId = partido_nuevo_id();
            $totalCreados = 0;
            $totalAdelantados = 0;

            foreach ($calendarioGenerado as $jornada) {
                foreach ($jornada['dias'] as $dia) {
                    foreach ($dia['partidos'] as $p) {
                        $partidos[] = [
                            'id' => $siguienteId++,
                            'jornada' => $jornada['numero'],
                            'equipo_local' => $p['local'],
                            'equipo_visitante' => $p['visitante'],
                            'fecha' => $dia['fecha'],
                            'hora' => $p['hora'],
                            'cancha' => $p['cancha'],
                            'estado' => 'programado',
                            'marcador_local' => null,
                            'marcador_visitante' => null,
                            'fase' => 'grupos',
                            'arbitro' => '',
                            // Queda anotado en el propio encuentro para que el organizador
                            // sepa por qué esos dos equipos juegan dos veces ese fin de
                            // semana, y no parezca un error del calendario.
                            'observaciones' => !empty($p['adelantado']) ? 'Partido adelantado: estos dos equipos ya jugaron antes en esta misma jornada.' : '',
                            // Columnas NOT NULL del cronómetro: un encuentro nuevo las necesita
                            // explícitas (mismo motivo que al programar uno a mano).
                            'cronometro_estado' => 'detenido',
                            'cronometro_inicio' => null,
                            'cronometro_segundos' => 0,
                            'cronometro_periodo' => 1,
                            'cronometro_extra_min' => 0,
                        ];
                        $totalCreados++;
                        if (!empty($p['adelantado'])) {
                            $totalAdelantados++;
                        }
                    }
                }
            }

            partidos_guardar_todos($partidos, $torneo['id']);

            // Se recuerda cómo juega esta copa. Sin esto, al armar cuartos y semis la app
            // ya no sabía que se juega sábado y domingo, a qué hora ni qué fechas están
            // excluidas, y los cruces nacían todos el mismo día y sin hora.
            torneos_guardar(array_merge($torneo, [
                'calendario_config' => calendario_config_serializar($diasConfig, $canchas, $excluidas),
            ]));

            $textoVueltas = $vueltasGenerar === 2 ? 'ida y vuelta' : 'una vuelta';
            $nombresDias = implode(' y ', array_map(fn($d) => mb_strtolower(CALENDARIO_DIAS[$d['dia']]), $diasConfig));
            bitacora_registrar(
                'calendario_generado',
                "Calendario generado: {$totalCreados} encuentros en " . count($calendarioGenerado) . " jornadas ({$textoVueltas}, " . count($equipoIds) . " equipos, se juega {$nombresDias}, {$totalAdelantados} partidos adelantados)",
                $torneo['id']
            );

            $aviso = "Calendario generado: {$totalCreados} encuentros en " . count($calendarioGenerado) . ' jornadas.';
            if ($totalAdelantados > 0) {
                $aviso .= " {$totalAdelantados} son partidos adelantados para llenar el cupo del fin de semana.";
            }
            if (!empty($excluidas)) {
                $aviso .= ' Se saltaron ' . count($excluidas) . ' fecha(s) excluida(s).';
            }
            // Que quede claro si el calendario aterrizó en la fecha de la final o si
            // generó "al aire". Sin este aviso, una copa sin fecha de cierre configurada
            // generaba sin ancla y el organizador no tenía forma de saberlo.
            if ($fechaFinLiga !== '') {
                $aviso .= ' La temporada está repartida para cerrar con la final el ' . formatear_fecha_corta($fechaFinLiga) . '.';
            } else {
                $aviso .= ' Ojo: esta copa no tiene fecha de cierre configurada, así que el calendario termina cuando se acaban los partidos. Ponle fecha de fin en la configuración de la copa para que la final aterrice en un día exacto.';
            }
            redirigir_con_mensaje(url('admin/partidos.php'), 'success', $aviso);
        }
    }

    if (($_POST['accion'] ?? '') === 'guardar') {
        $id = (int) ($_POST['id'] ?? 0);
        $local = (int) $_POST['equipo_local'];
        $visitante = (int) $_POST['equipo_visitante'];
        $estado = (string) $_POST['estado'];
        $fase = (string) ($_POST['fase'] ?? 'grupos');

        if (!in_array($fase, $fasesValidas, true)) {
            $fase = 'grupos';
        }

        if ($local === $visitante) {
            $errores[] = 'El equipo local y el visitante no pueden ser el mismo.';
        }
        if (!isset($equiposPorId[$local]) || !isset($equiposPorId[$visitante])) {
            $errores[] = 'Selecciona equipos válidos.';
        }

        // --- Triunfo por default (W.O.) ---
        // El organizador elige quién gana y la app fija el marcador reglamentario (3-0 en
        // fútbol, 20-0 en basketball). No se asignan goles a nadie: el resultado no salió
        // de jugar. El encuentro queda jugado y el recálculo desde eventos lo respeta.
        $porDefault = (string) ($_POST['por_default'] ?? '');
        if (!in_array($porDefault, ['', 'local', 'visitante'], true)) {
            $porDefault = '';
        }

        // El marcador ya no se captura en este formulario: se calcula desde los goles
        // registrados en Eventos. Para un encuentro existente se deriva de sus goles
        // (conservando un marcador histórico si aún no hay goles); uno nuevo empieza 0-0.
        $partidoExistente = $id > 0 ? db_buscar_por_id($partidos, $id) : null;
        if ($porDefault !== '') {
            [$ganador, $perdedor] = marcador_por_default($torneo['deporte'] ?? null, $torneo);
            $marcadorLocal = $porDefault === 'local' ? $ganador : $perdedor;
            $marcadorVisitante = $porDefault === 'visitante' ? $ganador : $perdedor;
            $estado = 'jugado'; // un default ES un resultado en firme
        } elseif ($partidoExistente !== null) {
            // Si el W.O. se está QUITANDO, el marcador vuelve a salir de los goles reales.
            $sinDefault = array_merge($partidoExistente, ['por_default' => false]);
            [$marcadorLocal, $marcadorVisitante] = marcador_jugado_desde_eventos($torneo['id'], $sinDefault, $torneo['deporte'] ?? null);
        } else {
            $marcadorLocal = 0;
            $marcadorVisitante = 0;
        }

        if ($porDefault === '' && $estado === 'jugado' && es_voleibol($torneo['deporte'] ?? null)) {
            $errorSets = $partidoExistente !== null ? voleibol_error_al_cerrar($partidoExistente, $torneo) : 'Guarda el encuentro como "Programado", carga los sets en la ficha del partido y luego márcalo como jugado.';
            if ($errorSets !== '') {
                $errores[] = $errorSets;
            }
        } elseif ($porDefault === '' && $estado === 'jugado' && $marcadorLocal === $marcadorVisitante && !partido_empate_permitido($torneo, ['fase' => $fase])) {
            $txtAnot = mb_strtolower(etiqueta_anotaciones($torneo['deporte'] ?? null));
            if ($partidoExistente !== null) {
                $errores[] = "Esta copa no permite empates: registra los {$txtAnot} en la ficha de Eventos para definir un ganador antes de marcar el encuentro como jugado.";
            } else {
                $errores[] = "Esta copa no permite empates. Guarda el encuentro como \"Programado\", registra los {$txtAnot} en Eventos y luego márcalo como jugado.";
            }
        }

        // --- Jornada ---
        // Se deduce de la fecha en lugar de escribirse a mano: los encuentros del mismo
        // fin de semana caen en la misma jornada y una fecha nueva abre la siguiente. Solo
        // si el organizador marca "ajustar manualmente" se toma lo que él escribió, y aun
        // así con tope, para que no salga una jornada 30 en un torneo de cinco.
        $fechaPartido = (string) ($_POST['fecha'] ?? '');
        $jornadaAutomatica = jornada_por_fecha($partidos, $fechaPartido, $id);
        $jornadaManual = !empty($_POST['jornada_manual']);
        $jornada = $jornadaAutomatica;

        if ($jornadaManual) {
            $jornada = (int) ($_POST['jornada'] ?? 0);
            $tope = jornada_maxima_permitida($partidos, $id);
            if ($jornada < 1) {
                $errores[] = 'La jornada debe ser 1 o mayor.';
            } elseif ($jornada > $tope) {
                $errores[] = "La jornada más alta que puedes usar ahora es la {$tope}. Para llegar a la {$jornada} tendrías que programar antes las jornadas intermedias.";
            }
        }

        if (empty($errores)) {
            $datos = [
                'jornada' => $jornada,
                'equipo_local' => $local,
                'equipo_visitante' => $visitante,
                'fecha' => (string) $_POST['fecha'],
                'hora' => (string) $_POST['hora'],
                'cancha' => trim((string) $_POST['cancha']),
                'estado' => $estado,
                // Marcador derivado de los goles. Un encuentro jugado siempre lleva marcador
                // (0-0 incluido); uno programado solo lo muestra si ya tiene goles cargados.
                'marcador_local' => ($estado === 'jugado' || $marcadorLocal !== 0 || $marcadorVisitante !== 0) ? $marcadorLocal : null,
                'marcador_visitante' => ($estado === 'jugado' || $marcadorLocal !== 0 || $marcadorVisitante !== 0) ? $marcadorVisitante : null,
                'fase' => $fase,
                'arbitro' => trim((string) ($_POST['arbitro'] ?? '')),
                'observaciones' => trim((string) ($_POST['observaciones'] ?? '')),
                // Nombre propio del encuentro (solo fuera de la temporada regular).
                'etiqueta' => $fase === 'grupos' ? '' : mb_substr(trim((string) ($_POST['etiqueta'] ?? '')), 0, 60),
                'por_default' => $porDefault !== '',
            ];

            if ($porDefault !== '') {
                bitacora_registrar('partido_default', 'Encuentro #' . ($id ?: 'nuevo') . ' marcado ganado por default (' . $porDefault . ')', $torneo['id']);
            }

            if ($id > 0) {
                foreach ($partidos as &$p) {
                    if ($p['id'] === $id) {
                        $p = array_merge($p, $datos, ['id' => $id]);
                    }
                }
                unset($p);
                $mensaje = 'Encuentro actualizado correctamente.';
            } else {
                $datos['id'] = partido_nuevo_id();
                // Estado inicial del cronómetro: estas columnas son NOT NULL en la base,
                // así que un encuentro NUEVO debe traerlas explícitas — sin esto, el
                // INSERT fallaba con "error inesperado" al programar cualquier encuentro.
                // En una edición no se tocan (array_merge conserva las del partido).
                $datos['cronometro_estado'] = 'detenido';
                $datos['cronometro_inicio'] = null;
                $datos['cronometro_segundos'] = 0;
                $datos['cronometro_periodo'] = 1;
                $datos['cronometro_extra_min'] = 0;
                $partidos[] = $datos;
                $mensaje = 'Encuentro programado correctamente.';
            }

            partidos_guardar_todos($partidos, $torneo['id']);
            bitacora_registrar($id > 0 ? 'partido_editado' : 'partido_creado', 'Encuentro ' . ($id > 0 ? "#{$id}" : "#{$datos['id']}") . ' — ' . ($equiposPorId[$local]['nombre'] ?? '?') . ' vs ' . ($equiposPorId[$visitante]['nombre'] ?? '?') . ' (' . $datos['fecha'] . ')', $torneo['id']);
            // Se vuelve al encuentro recién guardado (o al recién creado), con su jornada
            // abierta: es el que el organizador quiere ver para comprobar cómo quedó.
            redirigir_con_mensaje(url('admin/partidos.php?ir=' . ($id > 0 ? $id : (int) $datos['id'])), 'success', $mensaje);
        } else {
            $partidoEditar = array_merge($_POST, ['id' => $id]);
            $accion = $id > 0 ? 'editar' : 'nuevo';
        }
    }
}

$jornadas = partidos_por_jornada($partidos);
$playoffsPorFase = partidos_playoffs_por_fase($partidos, $fasesTorneo);

// --- El mensaje de la jornada para el grupo de WhatsApp ---
//
// Todo lo que el organizador termina escribiendo a mano cada semana ya está en la app.
// Aquí se arma el texto completo: los encuentros con su hora y cancha, y pegado a cada
// uno quién no puede jugar y quién debe multa. Lo que se busca es que deje de contestar
// diez veces lo mismo en el grupo.
$textoMensaje = '';
$jornadaMensaje = 0;
$fechaMensaje = '';
$notaMensaje = '';
if ($accion === 'mensaje') {
    $jornadaMensaje = (int) ($_GET['jornada'] ?? 0);
    $notaMensaje = mb_substr(trim((string) ($_GET['nota'] ?? '')), 0, 300);
    $listaJornada = $jornadas[$jornadaMensaje] ?? [];
    // Mensaje de UN DÍA (fases finales): todos los encuentros de esa fecha, de cualquier
    // fase, por hora. El sábado de semifinales también se juegan los de ubicación.
    $fechaPedida = (string) ($_GET['fecha'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaPedida) && strtotime($fechaPedida) !== false) {
        $fechaMensaje = $fechaPedida;
        $listaJornada = array_values(array_filter($partidos, fn($p) => (string) ($p['fecha'] ?? '') === $fechaMensaje));
        usort($listaJornada, fn($a, $b) => strcmp((string) $a['hora'], (string) $b['hora']) ?: ((int) $a['id'] <=> (int) $b['id']));
    }

    $jugadoresPorId = jugadores_por_id(jugadores_listar($torneo['id']));

    // Los castigos se calculan UNA vez para toda la copa y después se aplican partido por
    // partido. Preguntarlos por encuentro leía los eventos de la copa entera ocho veces
    // seguidas para armar un solo mensaje.
    $eventosCopa = eventos_de_torneo($torneo['id']);
    $castigosCopa = torneo_aplica_suspensiones($torneo)
        ? disciplina_castigos_desde_eventos($eventosCopa, $torneo, $partidos)
        : [];

    // Quiénes van a la próxima amarilla, para avisarlo en el mismo mensaje.
    $acumulacionCopa = disciplina_acumulacion_desde_eventos($eventosCopa, $torneo, $partidos);

    // La deuda exigible PARA esta jornada: las multas de jornadas anteriores. Una tarjeta
    // de esta misma fecha todavía no vence (ver sanciones_filtrar_vigentes).
    $deudaVigente = !torneo_cobra_multas($torneo) ? [] : ($fechaMensaje !== ''
        ? sanciones_filtrar_vigentes_antes_de(sanciones_listar($torneo['id'], SANCION_PENDIENTE), $partidos, $fechaMensaje) /* día de fase final */
        : sanciones_deuda_vigente_para_jornada($torneo['id'], $partidos, $jornadaMensaje));

    $paraMensaje = [];
    foreach ($listaJornada as $p) {
        $avisos = [];
        $equiposDelPartido = [(int) $p['equipo_local'], (int) $p['equipo_visitante']];

        $suspendidosDelPartido = disciplina_suspendidos_desde_castigos($castigosCopa, $p, $partidos, $jugadoresPorId);
        foreach ($suspendidosDelPartido as $jid => $info) {
            $jug = $jugadoresPorId[$jid] ?? null;
            $avisos[] = mensaje_aviso_suspendido(
                jugador_nombre($jug),
                (string) ($equiposPorId[(int) ($jug['equipo_id'] ?? 0)]['nombre'] ?? ''),
                (string) ($info['detalle'] ?? '')
            );
        }

        foreach ($deudaVigente as $jid => $info) {
            $jug = $jugadoresPorId[$jid] ?? null;
            if ($jug === null || !in_array((int) $jug['equipo_id'], $equiposDelPartido, true)) {
                continue;
            }
            $avisos[] = mensaje_aviso_deudor(
                jugador_nombre($jug),
                (string) ($equiposPorId[(int) $jug['equipo_id']]['nombre'] ?? ''),
                sancion_monto_texto($torneo, (float) $info['total'])
            );
        }

        // Y quién va a la próxima amarilla. Va al grupo a propósito: es el aviso que le
        // permite al equipo cuidar a su jugador, y solo sirve ANTES del partido.
        foreach ($acumulacionCopa as $jid => $info) {
            $jug = $jugadoresPorId[$jid] ?? null;
            if ($jug === null || empty($info['al_borde']) || !in_array((int) $jug['equipo_id'], $equiposDelPartido, true)) {
                continue;
            }
            // Un suspendido ya no necesita este aviso: hoy no juega.
            if (isset($suspendidosDelPartido[$jid])) {
                continue;
            }
            $avisos[] = mensaje_aviso_al_borde(
                jugador_nombre($jug),
                (string) ($equiposPorId[(int) $jug['equipo_id']]['nombre'] ?? ''),
                (int) $info['hacia_suspension']
            );
        }

        $paraMensaje[] = [
            'fecha' => (string) ($p['fecha'] ?? ''),
            'hora' => (string) ($p['hora'] ?? ''),
            'cancha' => (string) ($p['cancha'] ?? ''),
            'local' => (string) ($equiposPorId[(int) $p['equipo_local']]['nombre'] ?? '?'),
            'visitante' => (string) ($equiposPorId[(int) $p['equipo_visitante']]['nombre'] ?? '?'),
            'etapa' => partido_nombre_fase($p),
            'avisos' => $avisos,
        ];
    }

    // url_copa_de() ya trae el dominio (SITE_ORIGIN): antes se le volvía a pegar y el
    // enlace del mensaje salía como "https://sitiohttps://sitio/...".
    $enlaceCopa = url_copa_de($torneo, 'index.php');
    $textoMensaje = $fechaMensaje !== ''
        ? mensaje_dia($torneo, $fechaMensaje, $paraMensaje, $enlaceCopa, $notaMensaje)
        : mensaje_jornada($torneo, $jornadaMensaje, $paraMensaje, $enlaceCopa, $notaMensaje);
}

// --- A qué encuentro hay que volver y qué jornada se abre ---
//
// La lista llega a tener 120 tarjetas. Cerrarlas por jornada ordena la pantalla, pero
// entonces hace falta saber CUÁL abrir: si no, después de cargar un evento el organizador
// vuelve a una lista toda cerrada y tiene que buscar su partido igual que antes.
//
//  - ?ir=<id> (viene de la ficha de eventos y de cada acción sobre un encuentro): se abre
//    la jornada de ESE partido y se baja hasta su tarjeta;
//  - sin ?ir: se abre la primera jornada que todavía tiene encuentros por jugar, que es
//    donde está trabajando quien entra un fin de semana cualquiera. Con todo jugado, la
//    última.
$irA = isset($_GET['ir']) ? (int) $_GET['ir'] : 0;
$jornadaAbierta = 0;
if ($irA > 0) {
    $partidoIr = db_buscar_por_id($partidos, $irA);
    $jornadaAbierta = $partidoIr !== null ? (int) ($partidoIr['jornada'] ?? 0) : 0;
}
if ($jornadaAbierta < 1) {
    foreach ($jornadas as $numJor => $listaJor) {
        if (array_filter($listaJor, fn($p) => ($p['estado'] ?? '') !== 'jugado')) {
            $jornadaAbierta = (int) $numJor;
            break;
        }
    }
    if ($jornadaAbierta < 1 && !empty($jornadas)) {
        $jornadaAbierta = (int) array_key_last($jornadas);
    }
}

// Vista previa del calendario. Solo tiene contenido cuando el organizador acaba de pedir
// "ver previa": el resto del tiempo el formulario se muestra vacío.
$previa = $previa ?? null;
$datosPrevios = $datosPrevios ?? [];

// Fase de grupos: tablas por grupo y si ya se puede armar el cuadro.
$tieneGrupos = torneo_tiene_grupos($torneo);
$tablasGrupo = $tieneGrupos ? grupos_tablas($equipos, $partidos, $torneo) : [];
$gruposPendientes = $tieneGrupos
    ? count(array_filter($partidos, fn($p) => ($p['fase'] ?? 'grupos') === 'grupos' && ($p['estado'] ?? '') !== 'jugado'))
    : 0;

// Qué ronda del cuadro se puede armar ahora. Vale para los dos formatos con fase final.
$pasoEliminacion = !empty($fasesTorneo)
    ? eliminacion_siguiente_paso($torneo, $partidos, $equiposPorId)
    : ['fase' => null, 'label' => '', 'origen' => null, 'listo' => false, 'motivo' => ''];
// Lo que mostraría la ventana "Armar …": cruces con fecha/hora/cancha sugeridas, para que
// el organizador las cambie antes de crear nada. Con un empate sin penales no se propone.
$choquesHorario = partidos_choques_horario($partidos, $equiposPorId);
$crucesDesactualizados = !empty($fasesTorneo) ? eliminacion_cruces_desactualizados($torneo, $partidos, $equiposPorId) : [];
$propuestaRonda = null;
if (!empty($pasoEliminacion['fase']) && !str_contains((string) $pasoEliminacion['motivo'], 'empatados')) {
    $clasificanVista = ['final' => 2, 'semifinal' => 4, 'cuartos' => 8, 'octavos' => 16][$pasoEliminacion['fase']] ?? 4;
    $propuestaRonda = $proponerRonda($pasoEliminacion, $clasificanVista);
}
$canchasCopa = array_values(array_filter(array_map('trim', (array) (calendario_config_del_torneo($torneo, $partidos)['canchas'] ?? []))));
// Para el formulario: qué jornada saldría y hasta cuál se puede corregir a mano. La
// automática real se recalcula al guardar con la fecha que se haya elegido; esta es solo
// la que corresponde hoy, para mostrarla como referencia.
$idFormulario = (int) ($partidoEditar['id'] ?? 0);
$jornadaSugerida = $idFormulario > 0 && isset($partidoEditar['jornada'])
    ? (int) $partidoEditar['jornada']
    : jornada_por_fecha($partidos, (string) ($partidoEditar['fecha'] ?? date('Y-m-d')), $idFormulario);
$jornadaTope = jornada_maxima_permitida($partidos, $idFormulario);
$jornadaManualMarcada = !empty($partidoEditar['jornada_manual']);
$faseSeleccionada = $partidoEditar['fase'] ?? ($_GET['fase'] ?? 'grupos');
if (!in_array($faseSeleccionada, $fasesValidas, true)) {
    $faseSeleccionada = 'grupos';
}

$seccion_activa = 'partidos';
$titulo_pagina = 'Encuentros';

// Para reordenar horarios arrastrando: SortableJS (con SRI, por si el CDN sirviera otra
// cosa) y el script de la pantalla. Sin SortableJS siguen funcionando las flechas.
$configCalendario = calendario_config_del_torneo($torneo, $partidos);
$scripts_extra = $accion === 'lista' ? [
    ['src' => 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js', 'integrity' => 'sha384-BSxuMLxX+FCbTdYec3TbXlnMGEEM2QXTFdtDaveen71o+jswm2J36+xFqp8k4VHM'],
    ['src' => asset_url('assets/js/ordenar_horarios.js')],
] : [];

vista_admin('admin/partidos', compact(
    'accion',
    'datosPrevios',
    'equipos',
    'equiposPorId',
    'errores',
    'gruposPendientes',
    'pasoEliminacion',
    'propuestaRonda',
    'crucesDesactualizados',
    'choquesHorario',
    'canchasCopa',
    'previa',
    'tablasGrupo',
    'tieneGrupos',
    'esLiga',
    'faseSeleccionada',
    'fasesTorneo',
    'fasesValidas',
    'jornadaManualMarcada',
    'jornadaAbierta',
    'jornadaMensaje',
    'fechaMensaje',
    'jornadas',
    'jornadaSugerida',
    'irA',
    'notaMensaje',
    'textoMensaje',
    'jornadaTope',
    'partidoEditar',
    'partidos',
    'playoffsPorFase',
    'seccion_activa',
    'titulo_pagina',
    'torneo',
    'configCalendario',
    'vistaEncuentros',
    'calendarioMes',
    'fechaSugerida',
    'scripts_extra'
));
