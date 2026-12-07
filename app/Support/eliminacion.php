<?php
declare(strict_types=1);

/**
 * El cuadro de eliminación directa: cómo se arma y cómo avanza.
 *
 * Sirve para los dos formatos que llegan a una fase final:
 *   - liga con fase final: los mejores de la tabla única entran al cuadro;
 *   - grupos + eliminación: los cruces salen de las tablas de grupo (ver grupos.php).
 *
 * A partir de ahí el avance es el mismo: los ganadores de una ronda arman la siguiente.
 * Nada se crea solo al cargar un resultado — cada ronda se genera con un botón, para que
 * el organizador pueda revisar los cruces antes de publicarlos y para que corregir un
 * marcador equivocado no dispare partidos fantasma.
 */

/**
 * Orden de siembra de un cuadro de N equipos.
 *
 * Devuelve las posiciones de la tabla en el orden en que se sientan en el cuadro, de forma
 * que los emparejamientos son las PAREJAS CONSECUTIVAS de la lista. Con 8 equipos da
 * [1, 8, 4, 5, 2, 7, 3, 6], o sea 1-8, 4-5, 2-7 y 3-6.
 *
 * No es un capricho: así el primero y el segundo de la tabla caen en mitades opuestas y
 * solo se pueden encontrar en la final, y cada equipo enfrenta al rival peor clasificado
 * que le corresponde. Es la siembra que usan todos los cuadros de verdad.
 *
 * @return array<int, int> Posiciones (1 = primero de la tabla).
 */
function eliminacion_orden_siembra(int $equipos): array
{
    if ($equipos < 2) {
        return [1];
    }

    $orden = [1, 2];
    while (count($orden) < $equipos) {
        $tamano = count($orden) * 2;
        $nuevo = [];
        foreach ($orden as $pos) {
            // Cada posición se "abre" en dos: ella misma y su complementaria del cuadro
            // del doble de tamaño. Es la construcción recursiva de toda siembra estándar.
            $nuevo[] = $pos;
            $nuevo[] = $tamano + 1 - $pos;
        }
        $orden = $nuevo;
    }

    return array_slice($orden, 0, $equipos);
}

/**
 * Cruces de la primera ronda de eliminación a partir de una tabla única.
 *
 * @param array $tabla Salida de calcular_tabla(), ya ordenada.
 * @param int $clasifican Cuántos entran al cuadro.
 * @return array{fase: string, cruces: array<int, array>, avisos: array<int, string>}
 */
function eliminacion_cruces_desde_tabla(array $tabla, int $clasifican): array
{
    $avisos = [];
    $clasifican = max(2, $clasifican);

    if (count($tabla) < $clasifican) {
        $avisos[] = 'Solo hay ' . count($tabla) . ' equipos en la tabla, así que el cuadro se arma con esos.';
        $clasifican = count($tabla);
    }

    // Un cuadro necesita una potencia de 2. Si el número de clasificados no lo es, se baja
    // a la potencia de 2 inmediatamente inferior en vez de inventar descansos.
    $potencia = 2;
    while ($potencia * 2 <= $clasifican) {
        $potencia *= 2;
    }
    if ($potencia !== $clasifican) {
        $avisos[] = "Con {$clasifican} clasificados no sale un cuadro parejo, así que entran los primeros {$potencia}.";
        $clasifican = $potencia;
    }

    if ($clasifican < 2) {
        return ['fase' => 'final', 'cruces' => [], 'avisos' => ['Hacen falta al menos 2 equipos para armar el cuadro.']];
    }

    $siembra = eliminacion_orden_siembra($clasifican);
    $cruces = [];
    for ($i = 0; $i < count($siembra); $i += 2) {
        $posLocal = $siembra[$i];
        $posVisitante = $siembra[$i + 1] ?? null;
        if ($posVisitante === null || !isset($tabla[$posLocal - 1], $tabla[$posVisitante - 1])) {
            continue;
        }
        $cruces[] = [
            'local' => $tabla[$posLocal - 1]['equipo'],
            'visitante' => $tabla[$posVisitante - 1]['equipo'],
            'etiqueta' => $posLocal . '° vs ' . $posVisitante . '° de la tabla',
        ];
    }

    return [
        'fase' => grupos_fase_para_cantidad($clasifican),
        'cruces' => $cruces,
        'avisos' => $avisos,
    ];
}

/**
 * Fases de eliminación de esta competencia, en el orden en que se juegan.
 *
 * @return array<int, string>
 */
function eliminacion_fases_ordenadas(array $torneo): array
{
    $fases = torneo_fases_playoff($torneo);

    return array_values(array_filter(FASES_PLAYOFF_CATALOGO, fn($f) => in_array($f, $fases, true)));
}

/**
 * Resultado de una ronda: quién ganó, quién perdió y qué falta.
 *
 * El tercer lugar no cuenta como ronda del cuadro: nadie avanza de ahí.
 *
 * @return array{ganadores: array, perdedores: array, pendientes: int, empatados: array}
 */
function eliminacion_resultado_ronda(array $partidos, string $fase, array $equiposPorId): array
{
    $deLaFase = array_values(array_filter($partidos, fn($p) => ($p['fase'] ?? '') === $fase));
    // Por fecha y hora: el orden importa porque los ganadores se emparejan de dos en dos
    // según cómo quedó armado el cuadro.
    usort($deLaFase, fn($a, $b) => strcmp(
        ($a['fecha'] ?? '') . ($a['hora'] ?? '') . str_pad((string) ($a['id'] ?? 0), 8, '0', STR_PAD_LEFT),
        ($b['fecha'] ?? '') . ($b['hora'] ?? '') . str_pad((string) ($b['id'] ?? 0), 8, '0', STR_PAD_LEFT)
    ));

    $ganadores = [];
    $perdedores = [];
    $pendientes = 0;
    $empatados = [];

    foreach ($deLaFase as $p) {
        if (($p['estado'] ?? '') !== 'jugado') {
            $pendientes++;
            continue;
        }
        $local = $equiposPorId[(int) $p['equipo_local']] ?? null;
        $visitante = $equiposPorId[(int) $p['equipo_visitante']] ?? null;
        if ($local === null || $visitante === null) {
            continue;
        }

        // Empate: decide la tanda de penales que se cargó en la ficha del partido. Si no
        // hay penales, la app no inventa un ganador: lo dice y espera.
        $lado = partido_ganador_lado($p);
        if ($lado === null) {
            $empatados[] = $local['nombre'] . ' vs ' . $visitante['nombre'];
            continue;
        }

        $ganadores[] = $lado === 'local' ? $local : $visitante;
        $perdedores[] = $lado === 'local' ? $visitante : $local;
    }

    return [
        'ganadores' => $ganadores,
        'perdedores' => $perdedores,
        'pendientes' => $pendientes,
        'empatados' => $empatados,
    ];
}

/**
 * Empareja una lista de equipos de dos en dos, en el orden en que viene.
 *
 * El orden ya trae la información del cuadro: los ganadores del primer y segundo partido
 * de una ronda se enfrentan en la siguiente. Por eso NO se reordena por posición ni por
 * nada más — reordenar aquí rompería la siembra que se armó al crear la primera ronda.
 *
 * @return array<int, array{local: array, visitante: array, etiqueta: string}>
 */
function eliminacion_emparejar(array $equipos, string $etiqueta = ''): array
{
    $cruces = [];
    for ($i = 0; $i + 1 < count($equipos); $i += 2) {
        $cruces[] = [
            'local' => $equipos[$i],
            'visitante' => $equipos[$i + 1],
            'etiqueta' => $etiqueta,
        ];
    }

    return $cruces;
}

/**
 * Fila de encuentro lista para guardar, con las columnas del cronómetro que la base exige.
 */
function eliminacion_fila_partido(int $id, array $local, array $visitante, string $fase, string $fecha, string $etiqueta): array
{
    return [
        'id' => $id,
        'jornada' => 1,
        'equipo_local' => (int) $local['id'],
        'equipo_visitante' => (int) $visitante['id'],
        'fecha' => $fecha,
        'hora' => '',
        'cancha' => '',
        'estado' => 'programado',
        'marcador_local' => null,
        'marcador_visitante' => null,
        'fase' => $fase,
        'arbitro' => '',
        'observaciones' => $etiqueta,
        'cronometro_estado' => 'detenido',
        'cronometro_inicio' => null,
        'cronometro_segundos' => 0,
        'cronometro_periodo' => 1,
        'cronometro_extra_min' => 0,
    ];
}

/**
 * Fases del cuadro tal como se están jugando: las configuradas, ajustadas al tamaño de
 * cuadro que se eligió al armar la primera ronda. Es lo que deben mostrar las pestañas.
 *
 * @return array<int, string>
 */
function eliminacion_fases_en_juego(array $torneo, array $partidos): array
{
    $configuradas = eliminacion_fases_ordenadas($torneo);
    if (empty($configuradas)) {
        return [];
    }

    $conteoPorFase = [];
    foreach ($partidos as $p) {
        $f = (string) ($p['fase'] ?? 'grupos');
        $conteoPorFase[$f] = ($conteoPorFase[$f] ?? 0) + 1;
    }

    // El tamaño del cuadro lo decide el organizador al armar la primera ronda ("Clasifican
    // 2/4/8/16"), así que puede no coincidir con lo configurado en la copa. Manda la ronda
    // que ya existe: las anteriores se saltan y las que falten hasta la final se agregan.
    $primera = eliminacion_primera_ronda_creada($partidos);
    if ($primera === null) {
        return $configuradas;
    }
    $desde = (int) array_search($primera, FASES_PLAYOFF_CATALOGO, true);
    $hastaSemi = $desde <= (int) array_search('semifinal', FASES_PLAYOFF_CATALOGO, true);

    return array_values(array_filter(
        array_slice(FASES_PLAYOFF_CATALOGO, $desde),
        fn($f) => $f !== 'tercer_lugar'
            || ($hastaSemi && in_array('tercer_lugar', $configuradas, true))
            || !empty($conteoPorFase['tercer_lugar'])
    ));
}

/**
 * Primera ronda del cuadro que ya tiene encuentros (sin contar el tercer lugar), o null.
 */
function eliminacion_primera_ronda_creada(array $partidos): ?string
{
    $presentes = array_flip(array_map(fn($p) => (string) ($p['fase'] ?? 'grupos'), $partidos));
    foreach (FASES_PLAYOFF_CATALOGO as $f) {
        if ($f !== 'tercer_lugar' && isset($presentes[$f])) {
            return $f;
        }
    }

    return null;
}

/**
 * Cuántos equipos de la tabla entran al cuadro, para marcar la zona de playoffs.
 *
 * Si la primera ronda ya está armada, son los que la juegan (2 por encuentro): así refleja
 * lo que el organizador eligió en "Clasifican". Si todavía no, sale de la primera fase
 * configurada (semifinal = 4, cuartos = 8...). 0 cuando no hay fase final.
 */
function eliminacion_cuantos_clasifican(array $torneo, array $partidos): int
{
    $porFase = ['dieciseisavos' => 32, 'octavos' => 16, 'cuartos' => 8, 'semifinal' => 4, 'final' => 2];
    $primera = eliminacion_primera_ronda_creada($partidos);
    if ($primera !== null) {
        $encuentros = count(array_filter($partidos, fn($p) => ($p['fase'] ?? '') === $primera));
        return $encuentros * 2;
    }
    foreach (eliminacion_fases_ordenadas($torneo) as $f) {
        if (isset($porFase[$f])) {
            return $porFase[$f];
        }
    }

    return 0;
}

/**
 * Qué ronda se puede armar ahora mismo, para saber qué botón ofrecerle al organizador.
 *
 * Recorre las fases en orden y devuelve la primera que todavía no tiene encuentros. Si esa
 * fase depende de una anterior, informa si la anterior ya terminó.
 *
 * @return array{fase: string|null, label: string, origen: string|null, listo: bool, motivo: string}
 */
function eliminacion_siguiente_paso(array $torneo, array $partidos, array $equiposPorId): array
{
    $configuradas = eliminacion_fases_ordenadas($torneo);
    if (empty($configuradas)) {
        return ['fase' => null, 'label' => '', 'origen' => null, 'listo' => false, 'motivo' => 'Esta competencia no tiene fase final configurada.'];
    }

    $conteoPorFase = [];
    foreach ($partidos as $p) {
        $f = (string) ($p['fase'] ?? 'grupos');
        $conteoPorFase[$f] = ($conteoPorFase[$f] ?? 0) + 1;
    }

    $fases = eliminacion_fases_en_juego($torneo, $partidos);
    // Rondas que se juegan una tras otra (el tercer lugar no lleva a nadie a la final).
    $rondas = array_values(array_diff($fases, ['tercer_lugar']));

    foreach ($fases as $fase) {
        if (!empty($conteoPorFase[$fase])) {
            continue; // esa ronda ya está creada
        }

        $label = FASES_LABEL[$fase] ?? $fase;

        // El tercer lugar sale de los PERDEDORES de la semifinal; las demás rondas, de los
        // ganadores de la ronda anterior del cuadro.
        $posRonda = array_search($fase, $rondas, true);
        $faseOrigen = $fase === 'tercer_lugar'
            ? 'semifinal'
            : ($posRonda !== false && $posRonda > 0 ? $rondas[$posRonda - 1] : null);

        if ($faseOrigen === null || empty($conteoPorFase[$faseOrigen])) {
            // Primera ronda del cuadro: sale de la tabla (o de las tablas de grupo).
            $pendientesRegular = count(array_filter(
                $partidos,
                fn($p) => ($p['fase'] ?? 'grupos') === 'grupos' && ($p['estado'] ?? '') !== 'jugado'
            ));

            return [
                'fase' => $fase,
                'label' => $label,
                'origen' => null,
                'listo' => $pendientesRegular === 0,
                'motivo' => $pendientesRegular === 0
                    ? ''
                    : "Faltan {$pendientesRegular} encuentros de la temporada regular por jugar. Las posiciones todavía pueden cambiar.",
            ];
        }

        $resultado = eliminacion_resultado_ronda($partidos, $faseOrigen, $equiposPorId);
        $labelOrigen = FASES_LABEL[$faseOrigen] ?? $faseOrigen;

        if (!empty($resultado['empatados'])) {
            return [
                'fase' => $fase,
                'label' => $label,
                'origen' => $faseOrigen,
                'listo' => false,
                'motivo' => 'Hay ' . count($resultado['empatados']) . ' encuentro(s) de ' . mb_strtolower($labelOrigen)
                    . ' que terminaron empatados (' . implode(', ', $resultado['empatados']) . '). En eliminación alguien tiene que pasar: carga los penales en la ficha del partido (Eventos) antes de seguir.',
            ];
        }

        return [
            'fase' => $fase,
            'label' => $label,
            'origen' => $faseOrigen,
            'listo' => $resultado['pendientes'] === 0,
            'motivo' => $resultado['pendientes'] === 0
                ? ''
                : "Faltan {$resultado['pendientes']} encuentro(s) de " . mb_strtolower($labelOrigen) . ' por jugar.',
        ];
    }

    return ['fase' => null, 'label' => '', 'origen' => null, 'listo' => false, 'motivo' => 'El cuadro ya está completo.'];
}

/**
 * Rondas que quedaron con un equipo equivocado porque se corrigió un resultado de la
 * ronda anterior DESPUÉS de armarlas (ej.: la semifinal se cargó 2-1, se armó la final,
 * y luego se corrigió a 1-2 o se definió por penales al revés). Sin esto la final se
 * jugaría con el equipo que en realidad quedó eliminado.
 *
 * Solo compara contra encuentros ya jugados y definidos de la ronda anterior: si el
 * ganador de un cruce no está en la ronda siguiente pero su rival sí, ese rival está de
 * más y hay que cambiarlo (en el tercer lugar es al revés: van los perdedores).
 *
 * @return array<int, array{fase: string, origen: string, cambios: array<int, array{sale: array, entra: array, partido_id: int, jugado: bool}>}>
 */
function eliminacion_cruces_desactualizados(array $torneo, array $partidos, array $equiposPorId): array
{
    $fases = eliminacion_fases_en_juego($torneo, $partidos);
    $rondas = array_values(array_diff($fases, ['tercer_lugar']));
    $porFase = [];
    foreach ($partidos as $p) {
        $porFase[(string) ($p['fase'] ?? 'grupos')][] = $p;
    }

    $resultado = [];
    foreach ($fases as $fase) {
        if (empty($porFase[$fase])) {
            continue;
        }
        $pos = array_search($fase, $rondas, true);
        $origen = $fase === 'tercer_lugar' ? 'semifinal' : ($pos !== false && $pos > 0 ? $rondas[$pos - 1] : null);
        if ($origen === null || empty($porFase[$origen])) {
            continue;
        }

        // Dónde está cada equipo dentro de la ronda que se revisa.
        $partidoDe = [];
        foreach ($porFase[$fase] as $p) {
            $partidoDe[(int) $p['equipo_local']] = $p;
            $partidoDe[(int) $p['equipo_visitante']] = $p;
        }

        $cambios = [];
        foreach ($porFase[$origen] as $p) {
            if (($p['estado'] ?? '') !== 'jugado') {
                continue;
            }
            $lado = partido_ganador_lado($p);
            if ($lado === null) {
                continue;
            }
            $ganador = (int) ($lado === 'local' ? $p['equipo_local'] : $p['equipo_visitante']);
            $perdedor = (int) ($lado === 'local' ? $p['equipo_visitante'] : $p['equipo_local']);
            [$debeEstar, $sobra] = $fase === 'tercer_lugar' ? [$perdedor, $ganador] : [$ganador, $perdedor];
            if (isset($partidoDe[$debeEstar]) || !isset($partidoDe[$sobra])) {
                continue;
            }
            if (!isset($equiposPorId[$debeEstar], $equiposPorId[$sobra])) {
                continue;
            }
            $cambios[] = [
                'sale' => $equiposPorId[$sobra],
                'entra' => $equiposPorId[$debeEstar],
                'partido_id' => (int) $partidoDe[$sobra]['id'],
                'jugado' => ($partidoDe[$sobra]['estado'] ?? '') === 'jugado',
            ];
        }

        if (!empty($cambios)) {
            $resultado[] = ['fase' => $fase, 'origen' => $origen, 'cambios' => $cambios];
        }
    }

    return $resultado;
}

/**
 * Lo que la portada pública muestra arriba de todo cuando ya empezaron las fases finales:
 * la ronda que se está jugando (la final junto con el tercer lugar, si los hay) en grande,
 * y las rondas anteriores en pequeño. Antes la portada seguía abriendo con la tabla de la
 * temporada regular aunque ya se estuviera jugando la final.
 *
 * @return array{titulo: string, fase: string, destacados: array, anteriores: array<string, array>}|null
 *   null si todavía no hay ningún encuentro de fase final.
 */
function eliminacion_resumen_portada(array $partidos): ?array
{
    $porFase = [];
    foreach ($partidos as $p) {
        $fase = (string) ($p['fase'] ?? 'grupos');
        if ($fase !== 'grupos') {
            $porFase[$fase][] = $p;
        }
    }
    if (empty($porFase)) {
        return null;
    }
    $ordenar = function (array $lista): array {
        usort($lista, fn($a, $b) => strcmp(
            ($a['fecha'] ?? '') . ' ' . ($a['hora'] ?? '') . str_pad((string) ($a['id'] ?? 0), 8, '0', STR_PAD_LEFT),
            ($b['fecha'] ?? '') . ' ' . ($b['hora'] ?? '') . str_pad((string) ($b['id'] ?? 0), 8, '0', STR_PAD_LEFT)
        ));
        return $lista;
    };

    // La ronda más avanzada del cuadro que ya tiene encuentros. La final y el tercer lugar
    // se presentan juntos (son el mismo día de cierre); sin cuadro, la ubicación.
    $actual = null;
    foreach (array_reverse(FASES_PLAYOFF_CATALOGO) as $f) {
        if (!empty($porFase[$f])) {
            $actual = $f;
            break;
        }
    }
    if ($actual === null) {
        $actual = (string) array_key_first($porFase);
    }
    $destacadas = $actual === 'final' || $actual === 'tercer_lugar' ? ['final', 'tercer_lugar'] : [$actual];

    $destacados = [];
    foreach ($destacadas as $f) {
        foreach ($ordenar($porFase[$f] ?? []) as $p) {
            $destacados[] = $p;
        }
    }
    // La final, primero aunque se juegue después del tercer lugar.
    usort($destacados, fn($a, $b) => (($a['fase'] ?? '') === 'final' ? 0 : 1) <=> (($b['fase'] ?? '') === 'final' ? 0 : 1));

    $anteriores = [];
    foreach (array_merge(array_reverse(FASES_PLAYOFF_CATALOGO), [FASE_UBICACION]) as $f) {
        if (!in_array($f, $destacadas, true) && !empty($porFase[$f])) {
            $anteriores[$f] = $ordenar($porFase[$f]);
        }
    }
    foreach ($porFase as $f => $lista) { // fases fuera del catálogo, por si acaso
        if (!in_array($f, $destacadas, true) && !isset($anteriores[$f])) {
            $anteriores[$f] = $ordenar($lista);
        }
    }

    $titulos = ['final' => 'Gran final', 'semifinal' => 'Semifinales', 'cuartos' => 'Cuartos de final', 'octavos' => 'Octavos de final', 'dieciseisavos' => 'Dieciseisavos de final'];
    return [
        'titulo' => $titulos[$destacadas[0] === 'final' && empty($porFase['final']) ? 'tercer_lugar' : $destacadas[0]] ?? (FASES_LABEL[$actual] ?? $actual),
        'fase' => $actual,
        'destacados' => $destacados,
        'anteriores' => $anteriores,
    ];
}
