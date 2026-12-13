<?php
declare(strict_types=1);

/**
 * Pruebas automatizadas de la lógica crítica de la plataforma: el cálculo de la tabla
 * de posiciones y el marcador derivado de eventos. Son las dos piezas donde un error
 * pasa desapercibido más tiempo y hace más daño (clasificaciones incorrectas).
 *
 * No necesitan base de datos ni servidor: solo PHP.
 *
 * Uso:  php scripts/tests.php
 * Sale con código 0 si todo pasa, 1 si algo falla (útil para CI).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la línea de comandos (CLI).');
}

// Solo las reglas de dominio: estas pruebas no tocan la base de datos a propósito, así
// que no cargan el bootstrap completo (ver config/bootstrap.php).
require_once __DIR__ . '/../app/Support/tabla.php';
require_once __DIR__ . '/../app/Support/liga.php';
require_once __DIR__ . '/../app/Support/voleibol.php';
require_once __DIR__ . '/../app/Models/Jugador.php';
require_once __DIR__ . '/../app/Support/fixture.php';
require_once __DIR__ . '/../app/Support/calendario.php';
require_once __DIR__ . '/../app/Support/licencia.php';
require_once __DIR__ . '/../app/Models/Sancion.php';
require_once __DIR__ . '/../app/Models/Cuenta.php';
require_once __DIR__ . '/../app/Support/excel.php';
require_once __DIR__ . '/../app/Support/upload.php';
require_once __DIR__ . '/../app/Support/reportes.php';
require_once __DIR__ . '/../app/Support/usuarios_panel.php';
require_once __DIR__ . '/../app/Support/seguridad.php';
require_once __DIR__ . '/../app/Support/disciplina.php';
require_once __DIR__ . '/../app/Support/helpers.php';
require_once __DIR__ . '/../app/Support/mensaje.php';
require_once __DIR__ . '/../app/Support/eliminacion.php';
require_once __DIR__ . '/../app/Support/podio.php';
if (!defined('LIMITE_TORNEOS_POR_DEFECTO')) {
    define('LIMITE_TORNEOS_POR_DEFECTO', 1);
}
// licencia.php usa el correo de contacto en sus mensajes; vive en config.php, que aquí no se carga.
if (!defined('CONTACTO_PLATAFORMA')) {
    define('CONTACTO_PLATAFORMA', 'contacto@prueba.test');
}

$fallos = 0;
$pruebas = 0;

function check(string $desc, mixed $obtenido, mixed $esperado): void
{
    global $fallos, $pruebas;
    $pruebas++;
    $ok = $obtenido === $esperado;
    if (!$ok) {
        $fallos++;
    }
    printf("%s | %s\n", $ok ? '  OK  ' : ' FALLA', $desc);
    if (!$ok) {
        printf("        obtenido: %s\n        esperado: %s\n", var_export($obtenido, true), var_export($esperado, true));
    }
}

// ---------------------------------------------------------------------------
echo "== calcular_tabla: fútbol (3-1-0, con empates) ==\n";

$equipos = [
    ['id' => 1, 'nombre' => 'Leones', 'ciudad' => ''],
    ['id' => 2, 'nombre' => 'Tigres', 'ciudad' => ''],
    ['id' => 3, 'nombre' => 'Pumas', 'ciudad' => ''],
];
$reglasFutbol = ['permite_empates' => true, 'puntos_victoria' => 3, 'puntos_empate' => 1, 'puntos_derrota' => 0];
$partidos = [
    // Leones 2-0 Tigres | Tigres 1-1 Pumas | Pumas 0-1 Leones
    ['id' => 10, 'fase' => 'grupos', 'estado' => 'jugado', 'fecha' => '2026-07-01', 'hora' => '10:00', 'equipo_local' => 1, 'equipo_visitante' => 2, 'marcador_local' => 2, 'marcador_visitante' => 0],
    ['id' => 11, 'fase' => 'grupos', 'estado' => 'jugado', 'fecha' => '2026-07-08', 'hora' => '10:00', 'equipo_local' => 2, 'equipo_visitante' => 3, 'marcador_local' => 1, 'marcador_visitante' => 1],
    ['id' => 12, 'fase' => 'grupos', 'estado' => 'jugado', 'fecha' => '2026-07-15', 'hora' => '10:00', 'equipo_local' => 3, 'equipo_visitante' => 1, 'marcador_local' => 0, 'marcador_visitante' => 1],
    // Programado: no debe contar
    ['id' => 13, 'fase' => 'grupos', 'estado' => 'programado', 'fecha' => '2026-07-22', 'hora' => '10:00', 'equipo_local' => 1, 'equipo_visitante' => 3, 'marcador_local' => null, 'marcador_visitante' => null],
    // Playoff: no debe contar para la tabla
    ['id' => 14, 'fase' => 'final', 'estado' => 'jugado', 'fecha' => '2026-08-01', 'hora' => '10:00', 'equipo_local' => 1, 'equipo_visitante' => 2, 'marcador_local' => 0, 'marcador_visitante' => 5],
];

$tabla = calcular_tabla($equipos, $partidos, $reglasFutbol);
$porNombre = [];
foreach ($tabla as $fila) {
    $porNombre[$fila['equipo']['nombre']] = $fila;
}

check('Leones lidera con 6 pts (2 victorias)', $porNombre['Leones']['pts'], 6);
check('Leones posición 1', $porNombre['Leones']['posicion'], 1);
check('Tigres y Pumas con 1 pt (empate entre sí)', [$porNombre['Tigres']['pts'], $porNombre['Pumas']['pts']], [1, 1]);
check('Leones PJ=2 (el programado y la final no cuentan)', $porNombre['Leones']['pj'], 2);
check('Leones DIF=+3 (3 a favor, 0 en contra)', $porNombre['Leones']['dif'], 3);
check('Tigres registra el empate (PE=1)', $porNombre['Tigres']['pe'], 1);
check('Desempate por DIF: Pumas (-1) arriba de Tigres (-2)', [$porNombre['Pumas']['posicion'], $porNombre['Tigres']['posicion']], [2, 3]);

// ---------------------------------------------------------------------------
echo "\n== calcular_tabla: basketball (2-0-1, sin empates) ==\n";

$reglasBasket = ['permite_empates' => false, 'puntos_victoria' => 2, 'puntos_empate' => 0, 'puntos_derrota' => 1];
$partidosBasket = [
    ['id' => 20, 'fase' => 'grupos', 'estado' => 'jugado', 'fecha' => '2026-07-01', 'hora' => '10:00', 'equipo_local' => 1, 'equipo_visitante' => 2, 'marcador_local' => 60, 'marcador_visitante' => 55],
    ['id' => 21, 'fase' => 'grupos', 'estado' => 'jugado', 'fecha' => '2026-07-08', 'hora' => '10:00', 'equipo_local' => 2, 'equipo_visitante' => 1, 'marcador_local' => 70, 'marcador_visitante' => 40],
];
$tablaB = calcular_tabla($equipos, $partidosBasket, $reglasBasket);
$porNombreB = [];
foreach ($tablaB as $fila) {
    $porNombreB[$fila['equipo']['nombre']] = $fila;
}
check('Basketball: 1 victoria + 1 derrota = 3 pts (2+1)', $porNombreB['Leones']['pts'], 3);
check('Basketball: Tigres también 3 pts, desempata DIF', $porNombreB['Tigres']['posicion'], 1);
check('Pumas sin jugar: 0 pts y última posición', [$porNombreB['Pumas']['pts'], $porNombreB['Pumas']['posicion']], [0, 3]);

// ---------------------------------------------------------------------------
echo "\n== marcador_desde_eventos: fútbol ==\n";

$evGol = fn(int $equipo, string $tipo = 'jugada') => ['tipo' => 'gol', 'equipo_id' => $equipo, 'tipo_gol' => $tipo];

check('2 goles local, 1 visitante', marcador_desde_eventos([$evGol(1), $evGol(1), $evGol(2)], 1, 2, 'futbol'), [2, 1]);
check('autogol del local suma al visitante', marcador_desde_eventos([$evGol(1, 'autogol')], 1, 2, 'futbol'), [0, 1]);
check('autogol del visitante suma al local', marcador_desde_eventos([$evGol(2, 'autogol')], 1, 2, 'futbol'), [1, 0]);
check('tarjetas y cambios no suman', marcador_desde_eventos([
    ['tipo' => 'amarilla', 'equipo_id' => 1],
    ['tipo' => 'cambio', 'equipo_id' => 2],
], 1, 2, 'futbol'), [0, 0]);
check('sin eventos: 0-0', marcador_desde_eventos([], 1, 2, 'futbol'), [0, 0]);

// ---------------------------------------------------------------------------
echo "\n== marcador_desde_eventos: basketball (1/2/3 puntos) ==\n";

check('libre+doble+triple local = 6', marcador_desde_eventos([
    $evGol(1, 'libre'), $evGol(1, 'doble'), $evGol(1, 'triple'),
], 1, 2, 'basketball'), [6, 0]);
check('triple visitante = 0-3', marcador_desde_eventos([$evGol(2, 'triple')], 1, 2, 'basketball'), [0, 3]);
check('tipo desconocido vale 1 (no revienta)', marcador_desde_eventos([$evGol(1, 'rarisimo')], 1, 2, 'basketball'), [1, 0]);

// ---------------------------------------------------------------------------
echo "\n== faltas_por_jugador: expulsión por acumulación ==\n";

$faltas = [];
for ($i = 0; $i < 5; $i++) {
    $faltas[] = ['tipo' => 'amarilla', 'jugador_id' => 7, 'equipo_id' => 1];
}
$faltas[] = ['tipo' => 'amarilla', 'jugador_id' => 8, 'equipo_id' => 1];
$conteo = faltas_por_jugador($faltas);
check('jugador 7 acumula 5 faltas (límite FIBA)', $conteo[7], LIMITE_FALTAS_EXPULSION);
check('jugador 8 solo 1', $conteo[8], 1);

// ---------------------------------------------------------------------------
echo "\n== Reglas por deporte: expulsión y duración de periodos ==\n";

check('fútbol: expulsión a las 2 amarillas (IFAB)', limite_faltas_expulsion('futbol'), 2);
check('basketball: expulsión a las 5 faltas (FIBA)', limite_faltas_expulsion('basketball'), 5);

check('fútbol 11 reglamentario: 45 min', torneo_duracion_periodo_min(['deporte' => 'futbol', 'modalidad' => 'futbol11']), 45);
check('fútbol 7 reglamentario: 25 min', torneo_duracion_periodo_min(['deporte' => 'futbol', 'modalidad' => 'futbol7']), 25);
check('fútbol sala reglamentario: 20 min', torneo_duracion_periodo_min(['deporte' => 'futbol', 'modalidad' => 'futbol5']), 20);
check('basketball FIBA reglamentario: 10 min', torneo_duracion_periodo_min(['deporte' => 'basketball', 'modalidad' => 'fiba']), 10);
check('basketball NBA: 12 min', torneo_duracion_periodo_min(['deporte' => 'basketball', 'modalidad' => 'nba']), 12);
check('duración personalizada gana a la reglamentaria', torneo_duracion_periodo_min(['deporte' => 'basketball', 'modalidad' => 'fiba', 'duracion_periodo_min' => 15]), 15);
check('copa vieja sin modalidad: default del deporte', torneo_duracion_periodo_min(['deporte' => 'futbol']), 45);
check('modalidad inválida cae al default', torneo_duracion_periodo_min(['deporte' => 'basketball', 'modalidad' => 'rarisima']), 10);

check('periodos fútbol: 2 tiempos', partido_periodo_maximo('futbol'), 2);
check('periodos basketball: 4 cuartos', partido_periodo_maximo('basketball'), 4);

// ---------------------------------------------------------------------------
echo "\n== Cronómetro: cuenta regresiva desde lo configurado + tiempo extra ==\n";

// Copa configurada a 15 min por tiempo (caso típico de liga amateur).
$copa15 = ['deporte' => 'futbol', 'modalidad' => 'futbol11', 'duracion_periodo_min' => 15];
$reloj0 = ['cronometro_estado' => 'pausado', 'cronometro_segundos' => 0, 'cronometro_periodo' => 1];

check('el periodo dura lo configurado (15 min = 900 s)', partido_duracion_periodo_segundos($reloj0, $copa15), 900);
check('recién iniciado quedan los 15 min completos', partido_cronometro_restante_segundos($reloj0, $copa15), 900);

$reloj10 = ['cronometro_estado' => 'pausado', 'cronometro_segundos' => 600, 'cronometro_periodo' => 1];
check('a los 10 min corridos quedan 5', partido_cronometro_restante_segundos($reloj10, $copa15), 300);

$relojAgotado = ['cronometro_estado' => 'pausado', 'cronometro_segundos' => 1200, 'cronometro_periodo' => 1];
check('pasado el tiempo el restante no baja de 0', partido_cronometro_restante_segundos($relojAgotado, $copa15), 0);

$relojExtra = ['cronometro_estado' => 'pausado', 'cronometro_segundos' => 900, 'cronometro_periodo' => 1, 'cronometro_extra_min' => 3];
check('el tiempo extra alarga el periodo (15+3 min)', partido_duracion_periodo_segundos($relojExtra, $copa15), 1080);
check('con 3 min extra quedan 180 s al cumplirse los 15', partido_cronometro_restante_segundos($relojExtra, $copa15), 180);
check('partido sin la columna de extras: 0 minutos', partido_minutos_extra($reloj0), 0);
check('minutos extra negativos se ignoran', partido_minutos_extra(['cronometro_extra_min' => -5]), 0);

// El minuto sugerido a los eventos no reinicia en cada tiempo/cuarto.
check('1er tiempo arranca en el minuto 0', partido_minuto_base(['cronometro_periodo' => 1], $copa15), 0);
check('2do tiempo de 15 min arranca en el 15', partido_minuto_base(['cronometro_periodo' => 2], $copa15), 15);
check('3er cuarto FIBA arranca en el 20', partido_minuto_base(['cronometro_periodo' => 3], ['deporte' => 'basketball', 'modalidad' => 'fiba']), 20);

check('partido jugado cuenta como finalizado', partido_finalizado(['estado' => 'jugado', 'cronometro_estado' => 'corriendo']), true);
check('cronómetro finalizado cuenta como finalizado', partido_finalizado(['estado' => 'programado', 'cronometro_estado' => 'finalizado']), true);
check('partido en curso no está finalizado', partido_finalizado(['estado' => 'programado', 'cronometro_estado' => 'corriendo']), false);

// ---------------------------------------------------------------------------
echo "\n== Formato: liga (solo puntos) vs campeonato (eliminación directa) ==\n";

$ligaConFases = ['modo' => 'liga', 'fases_playoff' => ['cuartos', 'final']];
$campeonato = ['modo' => 'copa', 'fases_playoff' => ['cuartos', 'final']];
$copaVieja = ['fases_playoff' => ['semifinal', 'final']];

check('modo liga se detecta', torneo_es_liga($ligaConFases), true);
check('modo copa no es liga', torneo_es_liga($campeonato), false);
check('copa sin modo guardado sigue siendo campeonato', torneo_es_liga($copaVieja), false);
// Clave: aunque queden fases guardadas de cuando era campeonato, una liga no muestra ninguna.
check('una liga nunca expone fases de playoff', torneo_fases_playoff($ligaConFases), []);
check('un campeonato conserva sus fases', torneo_fases_playoff($campeonato), ['cuartos', 'final']);
check('copa vieja conserva sus fases', torneo_fases_playoff($copaVieja), ['semifinal', 'final']);

// ---------------------------------------------------------------------------
echo "\n== Alineación: titulares según la modalidad y posiciones por deporte ==\n";

check('fútbol 11 juega con 11', torneo_jugadores_en_cancha(['deporte' => 'futbol', 'modalidad' => 'futbol11']), 11);
check('fútbol 7 juega con 7', torneo_jugadores_en_cancha(['deporte' => 'futbol', 'modalidad' => 'futbol7']), 7);
check('fútbol sala juega con 5', torneo_jugadores_en_cancha(['deporte' => 'futbol', 'modalidad' => 'futbol5']), 5);
check('basketball juega con 5', torneo_jugadores_en_cancha(['deporte' => 'basketball', 'modalidad' => 'fiba']), 5);
check('copa vieja sin modalidad usa el default del deporte', torneo_jugadores_en_cancha(['deporte' => 'futbol']), 11);

check('posición de fútbol con nombre largo', posicion_label('futbol', 'portero'), 'Portero');
check('posición de fútbol abreviada', posicion_label('futbol', 'portero', true), 'POR');
check('posición de basketball abreviada', posicion_label('basketball', 'pivot', true), 'P');
check('posición vacía se lee "Sin posición"', posicion_label('futbol', ''), 'Sin posición');
check('posición inexistente en el deporte no revienta', posicion_label('basketball', 'portero', true), '—');

// Titulares y banca de un equipo, ordenados por posición (portero primero) y luego dorsal.
$plantillaPrueba = jugadores_por_id([
    ['id' => 1, 'dorsal' => '10', 'nombre' => 'Ana', 'equipo_id' => 7],
    ['id' => 2, 'dorsal' => '1', 'nombre' => 'Bea', 'equipo_id' => 7],
    ['id' => 3, 'dorsal' => '5', 'nombre' => 'Caro', 'equipo_id' => 7],
    ['id' => 4, 'dorsal' => '9', 'nombre' => 'Dani', 'equipo_id' => 8],
]);
$alineacionPrueba = [
    ['jugador_id' => 1, 'equipo_id' => 7, 'titular' => true, 'posicion' => 'delantero'],
    ['jugador_id' => 2, 'equipo_id' => 7, 'titular' => true, 'posicion' => 'portero'],
    ['jugador_id' => 3, 'equipo_id' => 7, 'titular' => false, 'posicion' => 'defensa'],
    ['jugador_id' => 4, 'equipo_id' => 8, 'titular' => true, 'posicion' => 'delantero'],
];
$titulares7 = alineacion_de_equipo($alineacionPrueba, $plantillaPrueba, 7, true, 'futbol');
check('titulares del equipo 7: solo los suyos', count($titulares7), 2);
check('la portera va primero, aunque no tenga el dorsal más bajo del orden natural', $titulares7[0]['jugador']['nombre'], 'Bea');
$banca7 = alineacion_de_equipo($alineacionPrueba, $plantillaPrueba, 7, false, 'futbol');
check('banca del equipo 7', array_column(array_column($banca7, 'jugador'), 'nombre'), ['Caro']);
$alineacionHuerfana = [['jugador_id' => 99, 'equipo_id' => 7, 'titular' => true, 'posicion' => 'defensa']];
check('un jugador borrado de la plantilla no rompe la alineación', alineacion_de_equipo($alineacionHuerfana, $plantillaPrueba, 7, true, 'futbol'), []);

// ---------------------------------------------------------------------------
echo "\n== Generador de calendario (todos contra todos) ==\n";

/**
 * Resume un fixture para poder afirmar cosas sobre él: cuántas veces se enfrenta cada
 * par, cuántas veces juega cada equipo, si alguien se repite dentro de una jornada y
 * cuántos partidos de local le tocan a cada uno.
 */
function resumir_fixture(array $jornadas): array
{
    $cruces = [];
    $partidosPorEquipo = [];
    $localiasPorEquipo = [];
    $repiteEnJornada = false;

    foreach ($jornadas as $cruces_jornada) {
        $vistosEnJornada = [];
        foreach ($cruces_jornada as [$local, $visitante]) {
            $clave = min($local, $visitante) . '-' . max($local, $visitante);
            $cruces[$clave] = ($cruces[$clave] ?? 0) + 1;
            foreach ([$local, $visitante] as $eq) {
                $partidosPorEquipo[$eq] = ($partidosPorEquipo[$eq] ?? 0) + 1;
                if (isset($vistosEnJornada[$eq])) {
                    $repiteEnJornada = true;
                }
                $vistosEnJornada[$eq] = true;
            }
            $localiasPorEquipo[$local] = ($localiasPorEquipo[$local] ?? 0) + 1;
        }
    }

    return [
        'cruces' => $cruces,
        'partidos_por_equipo' => $partidosPorEquipo,
        'localias' => $localiasPorEquipo,
        'repite_en_jornada' => $repiteEnJornada,
    ];
}

// --- Par de equipos: el caso mínimo ---
$fixture2 = generar_fixture_round_robin([1, 2], 1);
check('2 equipos, una vuelta: 1 jornada', count($fixture2), 1);
check('2 equipos, una vuelta: 1 encuentro', count($fixture2[0]), 1);

// --- 8 equipos, una vuelta (par) ---
$fixture8 = generar_fixture_round_robin([1, 2, 3, 4, 5, 6, 7, 8], 1);
$r8 = resumir_fixture($fixture8);
check('8 equipos: 7 jornadas', count($fixture8), 7);
check('8 equipos: 28 encuentros', array_sum($r8['cruces']), 28);
check('8 equipos: cada par se enfrenta exactamente una vez', array_unique(array_values($r8['cruces'])), [1]);
check('8 equipos: nadie juega dos veces la misma jornada', $r8['repite_en_jornada'], false);
check('8 equipos: todos juegan 7 partidos', array_unique(array_values($r8['partidos_por_equipo'])), [7]);
check('8 equipos: 4 encuentros por jornada', array_unique(array_map('count', $fixture8)), [4]);
// Con 7 partidos por equipo la localía no puede ser exacta, pero sí repartida (3 o 4).
sort($r8['localias']);
$localias8 = array_values($r8['localias']);
check('8 equipos: la localía queda repartida (nadie con 0 ni con 7 de local)', min($localias8) >= 3 && max($localias8) <= 4, true);

// --- 5 equipos, una vuelta (impar: alguien descansa cada jornada) ---
$fixture5 = generar_fixture_round_robin([10, 20, 30, 40, 50], 1);
$r5 = resumir_fixture($fixture5);
check('5 equipos: 5 jornadas (una de descanso para cada uno)', count($fixture5), 5);
check('5 equipos: 10 encuentros', array_sum($r5['cruces']), 10);
check('5 equipos: cada par se enfrenta una vez', array_unique(array_values($r5['cruces'])), [1]);
check('5 equipos: 2 encuentros por jornada (el quinto descansa)', array_unique(array_map('count', $fixture5)), [2]);
check('5 equipos: todos juegan 4 partidos', array_unique(array_values($r5['partidos_por_equipo'])), [4]);
check('5 equipos: nadie juega dos veces la misma jornada', $r5['repite_en_jornada'], false);

// --- Ida y vuelta ---
$fixture6doble = generar_fixture_round_robin([1, 2, 3, 4, 5, 6], 2);
$r6 = resumir_fixture($fixture6doble);
check('6 equipos ida y vuelta: 10 jornadas', count($fixture6doble), 10);
check('6 equipos ida y vuelta: 30 encuentros', array_sum($r6['cruces']), 30);
check('6 equipos ida y vuelta: cada par se enfrenta dos veces', array_unique(array_values($r6['cruces'])), [2]);
check('6 equipos ida y vuelta: todos juegan 10 partidos', array_unique(array_values($r6['partidos_por_equipo'])), [10]);
// Lo que hace que la vuelta sea "vuelta": cada equipo juega la mitad de local y la mitad
// de visitante, porque el partido de regreso invierte la cancha.
check('6 equipos ida y vuelta: localía perfectamente pareja (5 y 5)', array_unique(array_values($r6['localias'])), [5]);
check('6 equipos ida y vuelta: nadie juega dos veces la misma jornada', $r6['repite_en_jornada'], false);

// Cada cruce de la ida aparece invertido en la vuelta.
$idaSolo = generar_fixture_round_robin([1, 2, 3, 4], 1);
$idaYVuelta = generar_fixture_round_robin([1, 2, 3, 4], 2);
$parJornada1Ida = $idaYVuelta[0][0];
$parMismaJornadaVuelta = $idaYVuelta[count($idaSolo)][0];
check('la vuelta invierte local y visitante del mismo cruce', $parMismaJornadaVuelta, [$parJornada1Ida[1], $parJornada1Ida[0]]);

// --- Casos borde ---
check('menos de 2 equipos no genera nada', generar_fixture_round_robin([1], 1), []);
check('sin equipos no genera nada', generar_fixture_round_robin([], 2), []);
check('equipos duplicados se ignoran (3 y 3 son el mismo)', count(generar_fixture_round_robin([1, 2, 3, 3], 1)), 3);
check('vueltas inválidas caen a una vuelta', count(generar_fixture_round_robin([1, 2, 3, 4], 0)), 3);

// --- Resumen previo que se le muestra al organizador antes de generar ---
check('resumen 10 equipos una vuelta: 45 encuentros', fixture_resumen(10, 1)['partidos'], 45);
check('resumen 10 equipos ida y vuelta: 90 encuentros', fixture_resumen(10, 2)['partidos'], 90);
check('resumen 10 equipos ida y vuelta: 18 jornadas', fixture_resumen(10, 2)['jornadas'], 18);
check('resumen avisa que con impares alguien descansa', fixture_resumen(7, 1)['descansa'], true);
check('resumen con pares: nadie descansa', fixture_resumen(8, 1)['descansa'], false);
check('resumen con menos de 2 equipos: nada que generar', fixture_resumen(1, 2), ['jornadas' => 0, 'partidos' => 0, 'descansa' => false]);
// El resumen mostrado y el fixture real tienen que coincidir, o el aviso mentiría.
check('el resumen coincide con el fixture real (9 equipos, ida y vuelta)', [
    count(generar_fixture_round_robin(range(1, 9), 2)),
    array_sum(resumir_fixture(generar_fixture_round_robin(range(1, 9), 2))['cruces']),
], [fixture_resumen(9, 2)['jornadas'], fixture_resumen(9, 2)['partidos']]);

check('vueltas del torneo: 2 se respeta', torneo_vueltas(['vueltas' => 2]), 2);
check('vueltas del torneo: copa vieja sin el campo juega una vuelta', torneo_vueltas([]), 1);
check('vueltas del torneo: valor raro cae a una vuelta', torneo_vueltas(['vueltas' => 7]), 1);

// ---------------------------------------------------------------------------
echo "\n== Voleibol (reglas FIVB) ==\n";
$v5 = ['deporte' => 'voleibol', 'modalidad' => 'voley6_5'];
$v3 = ['deporte' => 'voleibol', 'modalidad' => 'voley6_3'];
$playa = ['deporte' => 'voleibol', 'modalidad' => 'playa'];

check('set 25-23 es válido', voleibol_set_valido(25, 23, 25), true);
check('set 25-24 no es válido (falta diferencia de 2)', voleibol_set_valido(25, 24, 25), false);
check('set 26-24 es válido (deuce)', voleibol_set_valido(26, 24, 25), true);
check('set 30-27 no es válido (pasado el deuce gana por 2 justo)', voleibol_set_valido(30, 27, 25), false);
check('set 24-20 no es válido (no llegó a 25)', voleibol_set_valido(24, 20, 25), false);
check('set decisivo 15-13 es válido', voleibol_set_valido(15, 13, 15), true);
check('set de playa 21-19 es válido', voleibol_set_valido(21, 19, 21), true);

$r = voleibol_validar_sets([[25, 20], [22, 25], [25, 18], [25, 21]], $v5);
check('3-1 a cinco sets: sin errores y terminado', [$r['errores'], $r['terminado'], $r['marcador']], [[], true, [3, 1]]);
$r = voleibol_validar_sets([[25, 20], [22, 25], [25, 18], [20, 25], [15, 12]], $v5);
check('3-2 con quinto set a 15: válido', [$r['errores'], $r['marcador']], [[], [3, 2]]);
$r = voleibol_validar_sets([[25, 20], [22, 25], [25, 18], [20, 25], [25, 15]], $v5);
check('quinto set 25-15 no es válido (el decisivo se cierra en 15)', count($r['errores']), 1);
$r = voleibol_validar_sets([[25, 20], [25, 18], [25, 21], [25, 10]], $v5);
check('un set de más después de 3-0 es error', count($r['errores']), 1);
$r = voleibol_validar_sets([[25, 20], [22, 25]], $v5);
check('partido a medias: sin errores pero no terminado', [$r['errores'], $r['terminado']], [[], false]);
$r = voleibol_validar_sets([[25, 20], [20, 25], [15, 10]], $v3);
check('a tres sets: el tercero es el decisivo a 15', [$r['errores'], $r['terminado'], $r['marcador']], [[], true, [2, 1]]);
$r = voleibol_validar_sets([[21, 18], [21, 19]], $playa);
check('playa: 2-0 con sets a 21', [$r['errores'], $r['terminado']], [[], true]);

check('puntos FIVB 3-0: 3 y 0', voleibol_puntos_tabla(3, 0), [3, 0]);
check('puntos FIVB 3-1: 3 y 0', voleibol_puntos_tabla(3, 1), [3, 0]);
check('puntos FIVB 3-2: 2 y 1', voleibol_puntos_tabla(3, 2), [2, 1]);
check('puntos FIVB 2-1 (a tres sets): 2 y 1', voleibol_puntos_tabla(2, 1), [2, 1]);
check('puntos FIVB por default: 3 y 0', voleibol_puntos_tabla(3, 0, true), [3, 0]);
check('texto de sets ida y vuelta', voleibol_sets_a_texto(voleibol_parsear_sets('25-20, 22-25,basura,15-13')), '25-20,22-25,15-13');
check('W.O. de voleibol a cinco sets es 3-0', marcador_por_default('voleibol', $v5), [3, 0]);
check('W.O. de voleibol a tres sets es 2-0', marcador_por_default('voleibol', $v3), [2, 0]);
check('voleibol no tiene expulsión por acumular amarillas', limite_faltas_expulsion('voleibol') > 100, true);
check('posiciones de voleibol incluyen el líbero', isset(posiciones_catalogo('voleibol')['libero']), true);
check('6 en cancha en voleibol 6x6', torneo_jugadores_en_cancha($v5), 6);
check('2 en cancha en voleibol de playa', torneo_jugadores_en_cancha($playa), 2);
check('fútbol sigue con sus posiciones', isset(posiciones_catalogo('futbol')['portero']), true);
check('un deporte desconocido sigue tratándose como fútbol', deporte_clave('ajedrez'), 'futbol');

// Tabla FIVB: A gana 3-0 a B y 3-2 a C; B gana 3-1 a C.
// A: 2 ganados, 3+2 = 5 pts. B: 1 ganado, 0+3 = 3 pts. C: 0 ganados, 1+0 = 1 pt.
$eqV = [['id' => 1, 'nombre' => 'A'], ['id' => 2, 'nombre' => 'B'], ['id' => 3, 'nombre' => 'C']];
$pV = [
    ['id' => 1, 'equipo_local' => 1, 'equipo_visitante' => 2, 'marcador_local' => 3, 'marcador_visitante' => 0, 'estado' => 'jugado', 'fase' => 'grupos', 'fecha' => '2026-01-01', 'hora' => '10:00', 'sets' => '25-20,25-20,25-20'],
    ['id' => 2, 'equipo_local' => 1, 'equipo_visitante' => 3, 'marcador_local' => 3, 'marcador_visitante' => 2, 'estado' => 'jugado', 'fase' => 'grupos', 'fecha' => '2026-01-02', 'hora' => '10:00', 'sets' => '25-20,20-25,25-20,20-25,15-13'],
    ['id' => 3, 'equipo_local' => 2, 'equipo_visitante' => 3, 'marcador_local' => 3, 'marcador_visitante' => 1, 'estado' => 'jugado', 'fase' => 'grupos', 'fecha' => '2026-01-03', 'hora' => '10:00', 'sets' => '25-20,25-20,20-25,25-20'],
];
$tV = calcular_tabla($eqV, $pV, $v5 + ['permite_empates' => true]);
check('tabla FIVB: orden A, B, C', array_map(fn($f) => $f['equipo']['nombre'], $tV), ['A', 'B', 'C']);
check('tabla FIVB: puntos 5, 3, 1', array_map(fn($f) => $f['pts'], $tV), [5, 3, 1]);
check('tabla FIVB: el voleibol ignora "permite empates"', array_sum(array_map(fn($f) => $f['pe'], $tV)), 0);
check('tabla FIVB: sets a favor y en contra de A', [$tV[0]['pf'], $tV[0]['pc']], [6, 2]);
check('tabla FIVB: cociente de sets de A', $tV[0]['cociente_sets'], 3.0);

// Desempate: X y Y con 1 ganado y 3 pts cada uno; X tiene mejor cociente de sets.
$eqD = [['id' => 1, 'nombre' => 'X'], ['id' => 2, 'nombre' => 'Y'], ['id' => 3, 'nombre' => 'Z'], ['id' => 4, 'nombre' => 'W']];
$pD = [
    ['id' => 1, 'equipo_local' => 1, 'equipo_visitante' => 3, 'marcador_local' => 3, 'marcador_visitante' => 0, 'estado' => 'jugado', 'fase' => 'grupos', 'fecha' => '2026-01-01', 'hora' => '', 'sets' => '25-10,25-10,25-10'],
    ['id' => 2, 'equipo_local' => 2, 'equipo_visitante' => 4, 'marcador_local' => 3, 'marcador_visitante' => 1, 'estado' => 'jugado', 'fase' => 'grupos', 'fecha' => '2026-01-01', 'hora' => '', 'sets' => '25-10,10-25,25-10,25-10'],
];
$tD = calcular_tabla($eqD, $pD, $v5);
check('desempate FIVB por cociente de sets: X antes que Y', [$tD[0]['equipo']['nombre'], $tD[1]['equipo']['nombre']], ['X', 'Y']);

// ---------------------------------------------------------------------------
echo "\n== Inscripción y carnet ==\n";
check('documento con espacios y guiones se normaliza', documento_normalizar(' 2345 67890-0101 '), '2345678900101');
check('DPI de 13 dígitos es válido', documento_error('2345678900101'), '');
check('pasaporte con letras es válido', documento_error('GT1234567'), '');
check('documento vacío no se acepta', documento_error('') !== '', true);
check('documento con símbolos no se acepta', documento_error('ABC#123') !== '', true);
check('fecha de nacimiento válida', fecha_nacimiento_error('2001-05-04'), '');
check('fecha de nacimiento futura no', fecha_nacimiento_error(date('Y-m-d', strtotime('+1 day'))) !== '', true);
check('fecha imposible (31 de febrero) no', fecha_nacimiento_error('2001-02-31') !== '', true);
check('jugador viejo sin estado cuenta como inscrito', jugador_inscrito(['activo' => true]), true);
check('pendiente no está inscrito', jugador_inscrito(['inscripcion_estado' => 'pendiente']), false);
check('pendiente activo no puede alinearse', jugador_habilitado_plantilla(['activo' => true, 'inscripcion_estado' => 'pendiente']), false);
check('faltan datos para aprobar', inscripcion_faltante(['documento' => '', 'fecha_nacimiento' => '2001-01-01', 'foto' => '']), 'documento, foto');
$copaCarnet = [
    ['id' => 1, 'equipo_id' => 1, 'documento' => '2345678900101', 'carnet_numero' => 'VOL-2026-0007', 'carnet_token' => str_repeat('a', 24)],
    ['id' => 2, 'equipo_id' => 2, 'documento' => '', 'carnet_numero' => '', 'carnet_token' => ''],
    ['id' => 3, 'equipo_id' => 2, 'documento' => '', 'carnet_numero' => '', 'carnet_token' => ''],
];
check('el mismo documento en otro equipo se detecta', jugador_con_documento($copaCarnet, '2345678900101', 2)['id'] ?? null, 1);
check('el propio jugador no es su duplicado', jugador_con_documento($copaCarnet, '2345678900101', 1), null);
check('se asignan dos carnets', carnet_asignar($copaCarnet, [2, 3], ['deporte' => 'voleibol', 'temporada' => '2026']), 2);
check('numeración correlativa sigue al mayor', [$copaCarnet[1]['carnet_numero'], $copaCarnet[2]['carnet_numero']], ['VOL-2026-0008', 'VOL-2026-0009']);
check('el código del QR es aleatorio de 24 caracteres', (bool) preg_match('/^[a-f0-9]{24}$/', $copaCarnet[1]['carnet_token']), true);
check('un número ya asignado no cambia', carnet_asignar($copaCarnet, [1], ['deporte' => 'voleibol', 'temporada' => '2026']), 0);
check('se encuentra el jugador por el código del QR', jugador_por_carnet_token($copaCarnet, str_repeat('a', 24))['id'] ?? null, 1);
check('un código con formato raro no busca nada', jugador_por_carnet_token($copaCarnet, "' OR 1=1 --"), null);

// ---------------------------------------------------------------------------
echo "\n== Calendario: continuar una copa anclada a la fecha de cierre (caso Somos Hall) ==\n";

// 16 equipos, una vuelta (120 partidos). Ya hay 79 publicados; los 41 que faltan tienen
// que entrar en los 5 fines de semana que quedan antes de la liguilla (24-oct a 29-nov,
// sin el 31-oct/1-nov), repartidos parejo, y la final tiene que caer el 13-dic.
$diasSH = [
    ['dia' => 6, 'partidos' => 4, 'hora' => '08:00', 'intervalo' => 60],
    ['dia' => 0, 'partidos' => 5, 'hora' => '08:00', 'intervalo' => 60],
];
$excluidasSH = ['2026-10-31', '2026-11-01'];
$torneoSH = ['modo' => 'copa', 'fases_playoff' => ['cuartos', 'semifinal', 'tercer_lugar', 'final'], 'fecha_fin' => '2026-12-13'];
$equiposSH = range(1, 16);
check('la liguilla (cuartos a final) ocupa 2 fines de semana', calendario_bloques_playoffs($torneoSH, $diasSH, $excluidasSH), 2);

$fallasSH = [];
foreach ([1, 2, 3, 4, 5, 6] as $semillaSH) {
    $primeraParte = calendario_generar($equiposSH, ['vueltas' => 1, 'dias' => $diasSH, 'canchas' => ['Cancha'], 'fecha_inicio' => '2026-08-22', 'excluidas' => [], 'semilla' => $semillaSH * 13]);
    $ya = [];
    $hist = [];
    foreach ($primeraParte as $j) {
        foreach ($j['dias'] as $d) {
            foreach ($d['partidos'] as $p) {
                if (count($ya) < 79) {
                    $ya[] = [$p['local'], $p['visitante']];
                    $hist[] = $p + ['jornada' => $j['numero']];
                }
            }
        }
    }
    $resto = calendario_generar($equiposSH, [
        'vueltas' => 1, 'dias' => $diasSH, 'canchas' => ['Cancha'], 'fecha_inicio' => '2026-10-24',
        'excluidas' => $excluidasSH, 'semilla' => $semillaSH, 'fecha_fin' => '2026-12-13',
        'bloques_playoffs' => calendario_bloques_playoffs($torneoSH, $diasSH, $excluidasSH),
        'ya_programados' => $ya, 'historial' => $hist,
    ]);

    $vistos = [];
    foreach ($ya as [$a, $b]) {
        $vistos[min($a, $b) . '-' . max($a, $b)] = true;
    }
    $problemas = [];
    $doblaEn = [];
    $descansaEn = [];
    if (count($resto) !== 5) {
        $problemas[] = count($resto) . ' jornadas';
    }
    foreach ($resto as $j) {
        $enSemana = [];
        $porDia = [];
        foreach ($j['dias'] as $d) {
            $porDia[] = count($d['partidos']);
            $hoy = [];
            foreach ($d['partidos'] as $p) {
                $clave = min($p['local'], $p['visitante']) . '-' . max($p['local'], $p['visitante']);
                if (isset($vistos[$clave])) {
                    $problemas[] = "repetido $clave";
                }
                $vistos[$clave] = true;
                foreach ([$p['local'], $p['visitante']] as $e) {
                    if (isset($hoy[$e])) {
                        $problemas[] = "equipo $e dos veces el {$d['fecha']}";
                    }
                    $hoy[$e] = true;
                    $enSemana[$e] = ($enSemana[$e] ?? 0) + 1;
                    if ($enSemana[$e] > 2) {
                        $problemas[] = "equipo $e 3 veces en un fin de semana";
                    }
                }
                if (in_array($d['fecha'], $excluidasSH, true)) {
                    $problemas[] = "partido en fecha excluida {$d['fecha']}";
                }
            }
        }
        foreach ($enSemana as $e => $v) {
            if ($v === 2) {
                $doblaEn[$e] = true;
            }
        }
        foreach ($equiposSH as $e) {
            if (!isset($enSemana[$e])) {
                $descansaEn[$e] = true;
            }
        }
        if (count($porDia) === 2 && abs($porDia[0] - $porDia[1]) > 1) {
            $problemas[] = 'días disparejos ' . implode('/', $porDia);
        }
    }
    // Nadie dobla un fin de semana y descansa otro: con eso podría haber jugado los dos.
    foreach (array_keys($doblaEn) as $e) {
        if (isset($descansaEn[$e])) {
            $problemas[] = "equipo $e dobla y también descansa";
        }
    }
    if (count($vistos) !== 120) {
        $problemas[] = 'faltan cruces: ' . count($vistos) . ' de 120';
    }
    $previa = calendario_previa_playoffs($torneoSH, $resto, $diasSH, $excluidasSH);
    $fechasPrevia = [];
    foreach ($previa as $fase) {
        foreach ($fase['dias'] as $d) {
            $fechasPrevia[$fase['fase']][] = $d['fecha'];
        }
    }
    if (($fechasPrevia['cuartos'] ?? []) !== ['2026-12-05', '2026-12-06'] || ($fechasPrevia['final'] ?? []) !== ['2026-12-13']) {
        $problemas[] = 'liguilla fuera de fecha: ' . json_encode($fechasPrevia);
    }
    if ($problemas) {
        $fallasSH[$semillaSH] = $problemas;
    }
}
check('41 pendientes en 5 fines de semana, sin repetir, parejos y final el 13-dic (6 sorteos)', $fallasSH, []);

// Los 41 cruces REALES que quedaban en Somos Hall al 22-oct. Con el llenado anterior la
// Promoción 30 y la 40 doblaban en la jornada 10 y descansaban en la 14. Lo correcto: todos
// juegan los 5 fines de semana y solo doblan la 37 y la 48 (les quedaban 6 partidos).
$crucesReales = array_map(fn($x) => array_map('intval', explode('-', $x)), explode(' ', '37-40 58-30 47-52 43-36 48-53 45-50 30-40 41-46 59-60 59-45 52-46 50-41 37-47 48-40 60-43 53-30 58-36 37-46 53-50 43-41 60-52 58-59 40-47 30-48 36-45 52-36 47-30 48-58 45-41 53-60 46-59 43-40 50-37 48-46 58-43 59-37 52-53 47-41 37-48 45-60 36-50'));
$exactoSH = calendario_plan_exacto($crucesReales, 5, 9);
$resumenSH = ['jornadas' => count($exactoSH), 'descansos' => 0, 'doblan' => []];
foreach ($exactoSH as $lista) {
    $g = [];
    foreach ($lista as [$a, $b]) {
        $g[$a] = ($g[$a] ?? 0) + 1;
        $g[$b] = ($g[$b] ?? 0) + 1;
    }
    $resumenSH['descansos'] += 16 - count($g);
    foreach ($g as $e => $v) {
        if ($v === 2) {
            $resumenSH['doblan'][] = $e;
        }
    }
}
sort($resumenSH['doblan']);
check('Somos Hall real: 5 jornadas, nadie descansa, solo doblan la 37 y la 48', $resumenSH, ['jornadas' => 5, 'descansos' => 0, 'doblan' => [37, 48]]);

// ---------------------------------------------------------------------------
echo "\n== Ordenar horarios de una jornada (arrastrar tarjetas) ==\n";

$cfgOrden = ['dias' => [['dia' => 6, 'partidos' => 4, 'hora' => '15:00', 'intervalo' => 60], ['dia' => 0, 'partidos' => 5, 'hora' => '15:00', 'intervalo' => 60]], 'canchas' => ['Gimnasio'], 'excluidas' => []];
$jorOrden = [
    ['id' => 1, 'fecha' => '2026-10-24', 'hora' => '15:00', 'cancha' => 'Gimnasio', 'equipo_local' => 37, 'equipo_visitante' => 40, 'estado' => 'programado'],
    ['id' => 2, 'fecha' => '2026-10-24', 'hora' => '16:00', 'cancha' => 'Gimnasio', 'equipo_local' => 58, 'equipo_visitante' => 30, 'estado' => 'programado'],
    ['id' => 3, 'fecha' => '2026-10-24', 'hora' => '17:00', 'cancha' => 'Gimnasio', 'equipo_local' => 47, 'equipo_visitante' => 52, 'estado' => 'programado'],
    ['id' => 4, 'fecha' => '2026-10-25', 'hora' => '15:00', 'cancha' => 'Gimnasio', 'equipo_local' => 48, 'equipo_visitante' => 53, 'estado' => 'programado'],
    ['id' => 5, 'fecha' => '2026-10-25', 'hora' => '16:00', 'cancha' => 'Gimnasio', 'equipo_local' => 30, 'equipo_visitante' => 40, 'estado' => 'programado'],
];
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['3', '1', '2'], '2026-10-25' => ['4', '5']], $cfgOrden);
check('subir el de las 17:00 al primer lugar corre a los demás', $r['cambios'], [
    3 => ['fecha' => '2026-10-24', 'hora' => '15:00', 'cancha' => 'Gimnasio'],
    1 => ['fecha' => '2026-10-24', 'hora' => '16:00', 'cancha' => 'Gimnasio'],
    2 => ['fecha' => '2026-10-24', 'hora' => '17:00', 'cancha' => 'Gimnasio'],
]);
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['1', '2', '3', '4'], '2026-10-25' => ['5']], $cfgOrden);
check('pasar un encuentro del domingo al sábado: queda al final del sábado', [$r['error'], $r['cambios'][4] ?? null, $r['cambios'][5] ?? null], ['', ['fecha' => '2026-10-24', 'hora' => '18:00', 'cancha' => 'Gimnasio'], ['fecha' => '2026-10-25', 'hora' => '15:00', 'cancha' => 'Gimnasio']]);
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['1', '2', '3'], '2026-10-25' => ['4', '5']], $cfgOrden);
check('mismo orden: no cambia nada', $r, ['cambios' => [], 'error' => '']);
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['1', '2', '3', '5'], '2026-10-25' => ['4']], $cfgOrden);
check('un equipo dos veces el mismo día se rechaza', $r['error'] !== '' && $r['cambios'] === [], true);
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['1', '2', '3', '99'], '2026-10-25' => ['4', '5']], $cfgOrden);
check('un id ajeno a la jornada se rechaza', $r['error'] !== '', true);
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['1', '2'], '2026-10-25' => ['4', '5']], $cfgOrden);
check('si falta un encuentro se rechaza', $r['error'] !== '', true);
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['1', '1', '2', '3'], '2026-10-25' => ['4', '5']], $cfgOrden);
check('un id repetido se rechaza', $r['error'] !== '', true);
$r = calendario_reordenar_jornada($jorOrden, ['2026-11-07' => ['1', '2', '3'], '2026-10-25' => ['4', '5']], $cfgOrden);
check('una fecha que no es de la jornada se rechaza', $r['error'] !== '', true);
$r = calendario_reordenar_jornada($jorOrden, ['2026-10-24' => ['1 OR 1=1', '2', '3'], '2026-10-25' => ['4', '5']], $cfgOrden);
check('un id con texto raro se rechaza', $r['error'] !== '', true);
$r = calendario_reordenar_jornada($jorOrden, 'basura', $cfgOrden);
check('un orden que no es lista se rechaza', $r['error'] !== '', true);
$jorConJugado = $jorOrden;
$jorConJugado[0]['estado'] = 'jugado';
$r = calendario_reordenar_jornada($jorConJugado, ['2026-10-24' => ['3', '1', '2'], '2026-10-25' => ['5', '4']], $cfgOrden);
check('un día con partidos jugados no se puede tocar', $r['error'] !== '', true);
$r = calendario_reordenar_jornada($jorConJugado, ['2026-10-25' => ['5', '4']], $cfgOrden);
check('pero el otro día sí se reordena', $r['cambios'], [5 => ['fecha' => '2026-10-25', 'hora' => '15:00', 'cancha' => 'Gimnasio'], 4 => ['fecha' => '2026-10-25', 'hora' => '16:00', 'cancha' => 'Gimnasio']]);
$diasOrd = calendario_dias_de_jornada($jorConJugado, $cfgOrden);
check('el día con jugados queda marcado como bloqueado', array_column($diasOrd, 'bloqueado'), [true, false]);

// ---------------------------------------------------------------------------
echo "\n--- Licencia por campeonato ---\n";
check('licencia nueva dura los meses por defecto', licencia_hasta_por_defecto('2026-11-07'), '2027-05-07');
$sinLicencia = ['licencia_hasta' => null, 'cerrado_en' => null];
check('copa sin licencia (vieja o del super-admin) siempre activa', licencia_estado($sinLicencia, '2030-01-01'), LICENCIA_ACTIVA);
check('copa sin licencia es editable', torneo_editable($sinLicencia, false, '2030-01-01'), true);
$conLicencia = ['licencia_hasta' => '2026-12-31', 'cerrado_en' => null];
check('lejos del vencimiento: activa', licencia_estado($conLicencia, '2026-11-01'), LICENCIA_ACTIVA);
check('a 15 días del vencimiento: por vencer', licencia_estado($conLicencia, '2026-12-16'), LICENCIA_POR_VENCER);
check('el mismo día del vencimiento todavía es por vencer', licencia_estado($conLicencia, '2026-12-31'), LICENCIA_POR_VENCER);
check('un día después: en gracia', licencia_estado($conLicencia, '2027-01-01'), LICENCIA_EN_GRACIA);
check('en gracia todavía se puede editar', torneo_editable($conLicencia, false, '2027-01-15'), true);
check('último día de gracia = licencia + 15', licencia_ultimo_dia_editable($conLicencia), '2027-01-15');
check('pasada la gracia: vencida', licencia_estado($conLicencia, '2027-01-16'), LICENCIA_VENCIDA);
check('vencida no es editable', torneo_editable($conLicencia, false, '2027-01-16'), false);
check('vencida sí es editable para el super-admin', torneo_editable($conLicencia, true, '2027-01-16'), true);
$cerrada = ['licencia_hasta' => '2026-12-31', 'cerrado_en' => '2026-12-13 20:00:00'];
check('cerrada manda sobre la fecha: finalizada', licencia_estado($cerrada, '2026-12-14'), LICENCIA_FINALIZADA);
check('cerrada no es editable aunque falte para el vencimiento', torneo_editable($cerrada, false, '2026-12-14'), false);
check('cerrada sin licencia tampoco es editable', torneo_editable(['licencia_hasta' => null, 'cerrado_en' => '2026-12-13 20:00:00'], false), false);
check('fecha de fin dentro de la licencia: válida', licencia_validar_fecha_fin('2026-12-13', '2026-12-31'), '');
check('fecha de fin igual a la licencia: válida', licencia_validar_fecha_fin('2026-12-31', '2026-12-31'), '');
check('fecha de fin más allá de la licencia: error', licencia_validar_fecha_fin('2027-03-01', '2026-12-31') !== '', true);
check('sin licencia no hay tope de fecha de fin', licencia_validar_fecha_fin('2030-01-01', null), '');
check('fecha de fin vacía no se valida', licencia_validar_fecha_fin('', '2026-12-31'), '');
check('fecha legible', licencia_fecha_legible('2026-12-13 20:00:00'), '13/12/2026');

// ---------------------------------------------------------------------------
echo "\n--- Reportes ---\n";
$f = reporte_filtros(['tipo' => 'inventado', 'desde' => '2026-12-31', 'hasta' => '2026-01-01', 'estado' => 'raro', 'equipo_id' => '-3']);
check('tipo desconocido cae en tarjetas', $f['tipo'], 'tarjetas');
check('fechas al revés se voltean', [$f['desde'], $f['hasta']], ['2026-01-01', '2026-12-31']);
check('estado que no existe se ignora', $f['estado'], '');
check('equipo negativo queda en 0 (todos)', $f['equipo_id'], 0);
check('fecha mal escrita se descarta', reporte_filtros(['desde' => '31/12/2026'])['desde'], '');
check('en rango', reporte_en_rango('2026-11-07', '2026-11-01', '2026-11-30'), true);
check('fuera de rango', reporte_en_rango('2026-12-01', '2026-11-01', '2026-11-30'), false);
check('sin rango todo entra', reporte_en_rango('', '', ''), true);
check('con rango, fecha vacía (sin pagar) no entra', reporte_en_rango('', '2026-11-01', ''), false);
check('pago 01:30 UTC es el día anterior en Guatemala', reporte_fecha_local('2026-11-08 01:30:00+00'), '2026-11-07');

$datosRep = [
    'torneo' => ['deporte' => 'futbol', 'multa_amarilla' => 25, 'multa_roja' => 50, 'moneda' => 'Q'],
    'equipos' => [1 => ['id' => 1, 'nombre' => 'Norte'], 2 => ['id' => 2, 'nombre' => 'Sur']],
    'partidos' => [10 => ['id' => 10, 'jornada' => 1, 'fecha' => '2026-10-04', 'hora' => '08:00', 'equipo_local' => 1, 'equipo_visitante' => 2, 'estado' => 'jugado', 'marcador_local' => 2, 'marcador_visitante' => 1, 'fase' => 'grupos']],
    'jugadores' => [5 => ['id' => 5, 'equipo_id' => 2, 'dorsal' => '9', 'nombre' => 'Pérez', 'activo' => true], 6 => ['id' => 6, 'equipo_id' => 1, 'dorsal' => '10', 'nombre' => 'López', 'activo' => true]],
    'eventos' => [
        ['id' => 100, 'partido_id' => 10, 'tipo' => 'amarilla', 'equipo_id' => 2, 'jugador_id' => 5],
        ['id' => 101, 'partido_id' => 10, 'tipo' => 'roja', 'equipo_id' => 2, 'jugador_id' => 5],
        ['id' => 102, 'partido_id' => 10, 'tipo' => 'gol', 'equipo_id' => 1, 'jugador_id' => 6, 'minuto' => 20, 'tipo_gol' => 'jugada'],
        ['id' => 103, 'partido_id' => 10, 'tipo' => 'gol', 'equipo_id' => 2, 'jugador_id' => 5, 'minuto' => 30, 'tipo_gol' => 'autogol'],
    ],
    'sanciones' => [
        ['evento_id' => 100, 'jugador_id' => 5, 'monto' => 25.0, 'estado' => 'pagada', 'cobrada_en' => '2026-10-10 15:00:00+00', 'nota' => ''],
        ['evento_id' => 101, 'jugador_id' => 5, 'monto' => 50.0, 'estado' => 'pendiente', 'cobrada_en' => null, 'nota' => ''],
    ],
    'movimientos' => [],
];
$rep = reporte_armar(reporte_filtros(['tipo' => 'tarjetas']), $datosRep);
check('tarjetas: dos en el detalle', count($rep['secciones'][0]['filas']), 2);
check('tarjetas: la pagada lleva su fecha de pago', $rep['secciones'][0]['filas'][0][9], '2026-10-10');
check('tarjetas: totales del resumen (multas, pagado, pendiente)', array_slice($rep['secciones'][1]['pie'], 4, 3), [75.0, 25.0, 50.0]);
$rep = reporte_armar(reporte_filtros(['tipo' => 'tarjetas', 'fecha_por' => 'pago', 'desde' => '2026-10-10', 'hasta' => '2026-10-10']), $datosRep);
check('tarjetas por fecha de pago: solo la que se pagó ese día', count($rep['secciones'][0]['filas']), 1);
$rep = reporte_armar(reporte_filtros(['tipo' => 'tarjetas', 'estado' => 'pendiente']), $datosRep);
check('tarjetas: filtro de multa pendiente', $rep['secciones'][0]['filas'][0][6], 'Tarjeta roja');
$rep = reporte_armar(reporte_filtros(['tipo' => 'goles']), $datosRep);
check('goles: el autogol no entra en goleadores', count($rep['secciones'][0]['filas']), 1);
check('goles: pero sí sale en el detalle', count($rep['secciones'][2]['filas']), 2);
check('goles: por equipo no cuenta el autogol', $rep['secciones'][1]['pie'], ['TOTAL', 1]);
$rep = reporte_armar(reporte_filtros(['tipo' => 'resultados', 'equipo_id' => 2]), $datosRep);
check('resultados: el equipo visitante también ve su partido', $rep['secciones'][0]['filas'][0][6], '2 - 1');
$rep = reporte_armar(reporte_filtros(['tipo' => 'jugadores', 'equipo_id' => 2]), $datosRep);
check('jugadores: tarjetas y multa pendiente del jugador', array_slice($rep['secciones'][0]['filas'][0], 5), [1, 1, 50.0]);
$hojasRep = reporte_hojas_excel(reporte_armar(reporte_filtros(['tipo' => 'tarjetas']), $datosRep), 'Q');
check('excel: una hoja por sección', array_keys($hojasRep), ['Detalle de tarjetas', 'Resumen por equipo']);
check('excel: la columna de dinero dice la moneda', $hojasRep['Detalle de tarjetas'][0][7], 'Multa (Q)');
check('excel: la fecha va como fecha real (dd/mm/aaaa)', [$hojasRep['Detalle de tarjetas'][1][0]['estilo'], excel_serial_fecha('2026-10-04')], ['fecha', 46299]);
check('excel: serial de una fecha conocida (01/01/2026)', excel_serial_fecha('2026-01-01'), 46023);
$pieExcel = end($hojasRep['Detalle de tarjetas']);
check('excel: el detalle de tarjetas trae fila TOTAL con la suma de multas', [$pieExcel[0]['v'], $pieExcel[6]['v'], $pieExcel[7]['v'], $pieExcel[7]['estilo']], ['TOTAL', '2 tarjetas', 75.0, 'dinero_negrita']);
$repPagadas = reporte_armar(reporte_filtros(['tipo' => 'tarjetas', 'estado' => 'pagada']), $datosRep);
check('total con filtro "pagada" = lo cobrado', $repPagadas['secciones'][0]['pie'][7], 25.0);
$xmlHoja = excel_hoja_xml($hojasRep['Detalle de tarjetas']);
check('excel: la hoja usa los estilos de fecha y dinero', [str_contains($xmlHoja, '<v>46299</v>'), str_contains($xmlHoja, 's="2"'), str_contains($xmlHoja, 's="4"')], [true, true, true]);

// ---------------------------------------------------------------------------
echo "\n--- Panel de usuarios ---\n";
$filasU = usuarios_panel_filas(
    [
        ['id' => 1, 'email' => 'Cliente@Gmail.com', 'limite_torneos' => 2, 'creado_en' => '2026-10-01'],
        ['id' => 2, 'email' => 'nuevo@gmail.com', 'limite_torneos' => 1, 'creado_en' => '2026-11-01'],
    ],
    [
        ['id' => 10, 'email' => 'cliente@gmail.com', 'nombre' => 'Ana', 'suspendido_en' => null, 'ultimo_acceso' => '2026-11-08 10:00:00', 'creado_en' => '2026-10-02'],
        ['id' => 11, 'email' => 'boss@mj.com', 'nombre' => 'Jefe', 'suspendido_en' => '2026-11-01', 'ultimo_acceso' => null, 'creado_en' => '2026-01-01'],
        ['id' => 12, 'email' => 'ayuda@gmail.com', 'nombre' => 'Beto', 'suspendido_en' => '2026-11-05', 'ultimo_acceso' => null, 'creado_en' => '2026-09-01'],
    ],
    [10 => [['id' => 1, 'nombre' => 'Copa A']]],
    [10 => 2],
    ['boss@mj.com']
);
$porCorreo = array_column($filasU, null, 'email');
check('panel: un correo autorizado y su cuenta son UNA fila', count($filasU), 4);
check('panel: el super-admin va primero', $filasU[0]['email'], 'boss@mj.com');
check('panel: el super-admin no tiene límite ni se marca suspendido', [$porCorreo['boss@mj.com']['limite'], $porCorreo['boss@mj.com']['estado']], [null, USUARIO_ESTADO_ACTIVO]);
check('panel: organizador con cupo y copas consumidas', [$porCorreo['cliente@gmail.com']['rol'], $porCorreo['cliente@gmail.com']['usadas'], $porCorreo['cliente@gmail.com']['limite']], [USUARIO_ROL_ORGANIZADOR, 2, 2]);
check('panel: autorizado que no ha entrado = pendiente', $porCorreo['nuevo@gmail.com']['estado'], USUARIO_ESTADO_PENDIENTE);
check('panel: cuenta fuera de la lista y sin copas = colaborador', $porCorreo['ayuda@gmail.com']['rol'], USUARIO_ROL_COLABORADOR);
check('panel: cuenta suspendida', $porCorreo['ayuda@gmail.com']['estado'], USUARIO_ESTADO_SUSPENDIDO);
check('panel: resumen', usuarios_panel_resumen($filasU), ['total' => 4, 'activos' => 2, 'suspendidos' => 1, 'pendientes' => 1, 'copas' => 1]);

// ---------------------------------------------------------------------------
echo "\n--- Escudo sin fondo ---\n";
if (function_exists('imagecreatetruecolor')) {
    $png = function (bool $transparente): string {
        $im = imagecreatetruecolor(100, 100);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefill($im, 0, 0, $transparente ? imagecolorallocatealpha($im, 0, 0, 0, 127) : imagecolorallocate($im, 255, 255, 255));
        imagefilledellipse($im, 50, 50, 70, 70, imagecolorallocate($im, 139, 47, 217)); // el "escudo"
        ob_start(); imagepng($im); imagedestroy($im);
        return (string) ob_get_clean();
    };
    $jpg = function (): string {
        $im = imagecreatetruecolor(60, 60);
        ob_start(); imagejpeg($im); imagedestroy($im);
        return (string) ob_get_clean();
    };
    check('escudo PNG recortado (fondo transparente): sin fondo', imagen_tiene_fondo($png(true)), false);
    check('escudo PNG con fondo blanco: tiene fondo', imagen_tiene_fondo($png(false)), true);
    check('JPG: siempre tiene fondo', imagen_tiene_fondo($jpg()), true);
    check('archivo que no es imagen: no se puede revisar', imagen_tiene_fondo('no soy una imagen'), null);
    $optim = optimizar_imagen($png(true), 'image/png');
    $ic = icono_app_png($png(true), 180, true, 0.8);
    $icImg = imagecreatefromstring((string) $ic);
    check('ícono de iPhone: 180x180 y esquina blanca (iOS pinta de negro lo transparente)', [imagesx($icImg), imagesy($icImg), imagecolorat($icImg, 0, 0) & 0xFFFFFF], [180, 180, 0xFFFFFF]);
    check('ícono de Android "any": conserva la transparencia', imagen_tiene_fondo((string) icono_app_png($png(true), 192, false, 0.92)), false);
    check('ícono: imagen ilegible devuelve null (se usa el de la plataforma)', icono_app_png('basura', 192, false, 0.9), null);
    check('optimizar un PNG sin fondo NO le agrega fondo (bug de transparencia)', imagen_tiene_fondo($optim !== null ? $optim[0] : $png(true)), false);
} else {
    echo "  (GD no está instalado: se omiten las pruebas del escudo)\n";
}

// ---------------------------------------------------------------------------
echo "\n--- Seguridad ---\n";
check('escaneo: /wp-admin', seguridad_es_escaneo('/wp-admin/setup-config.php'), true);
check('escaneo: /.env', seguridad_es_escaneo('/.env'), true);
check('escaneo: phpMyAdmin en mayúsculas', seguridad_es_escaneo('/phpMyAdmin/index.php'), true);
check('escaneo: ruta codificada ..%2f', seguridad_es_escaneo('/copa/%2e%2e/%2e%2e/etc/passwd'), true);
check('no es escaneo: página normal de una copa', seguridad_es_escaneo('/liga-municipal/tabla.php'), false);
check('no es escaneo: enlace viejo roto', seguridad_es_escaneo('/liga-municipal/partido.php?id=999'), false);
check('navegador: Chrome en Android', seguridad_navegador_corto('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36'), 'Chrome · Android');
check('navegador: curl es robot', seguridad_navegador_corto('curl/8.4.0'), 'Robot / script');
check('filtros: periodo raro cae en 7 días e IP inválida se ignora', seguridad_filtros(['periodo' => 'x', 'ip' => '999.1.1.1']), ['periodo' => '7d', 'nivel' => '', 'tipo' => '', 'ip' => '']);
$evs = [
    ['tipo' => 'login_fallido', 'nivel' => SEG_AVISO, 'ip' => '1.1.1.1', 'usuario' => 'admin', 'creado_en' => '2026-11-09 10:00:00+00', 'user_agent' => 'curl/8'],
    ['tipo' => 'login_fallido', 'nivel' => SEG_AVISO, 'ip' => '1.1.1.1', 'usuario' => 'root', 'creado_en' => '2026-11-09 10:00:05+00', 'user_agent' => 'curl/8'],
    ['tipo' => 'login_bloqueado', 'nivel' => SEG_ALERTA, 'ip' => '1.1.1.1', 'usuario' => 'root', 'creado_en' => '2026-11-09 10:00:09+00', 'user_agent' => 'curl/8'],
    ['tipo' => 'login_fallido', 'nivel' => SEG_AVISO, 'ip' => '2.2.2.2', 'usuario' => 'prueba', 'creado_en' => '2026-11-09 09:00:00+00', 'user_agent' => ''],
    ['tipo' => 'login_ok', 'nivel' => SEG_INFO, 'ip' => '2.2.2.2', 'usuario' => 'prueba', 'creado_en' => '2026-11-09 09:00:30+00', 'user_agent' => ''],
    ['tipo' => 'login_ok', 'nivel' => SEG_INFO, 'ip' => '3.3.3.3', 'usuario' => 'otro', 'creado_en' => '2026-11-09 08:00:00+00', 'user_agent' => ''],
];
$res = seguridad_resumen($evs);
check('resumen: cifras', [$res['logins_ok'], $res['fallidos'], $res['alertas'], $res['ips']], [2, 3, 1, 3]);
check('resumen: la IP del ataque va primero, con los usuarios que probó', [$res['sospechosas'][0]['ip'], $res['sospechosas'][0]['usuarios']], ['1.1.1.1', ['admin', 'root']]);
check('resumen: una IP solo con logins exitosos no es sospechosa', count($res['sospechosas']), 2);

// ---------------------------------------------------------------------------
echo "\n--- Canchas del generador ---\n";
check('3 canchas con nombre', calendario_canchas_desde_formulario(['num_canchas' => '3', 'canchas' => ['Norte', 'Sur', 'Techada']]), ['Norte', 'Sur', 'Techada']);
check('casillas vacías se llaman Cancha N', calendario_canchas_desde_formulario(['num_canchas' => '3', 'canchas' => ['Norte', '', '']]), ['Norte', 'Cancha 2', 'Cancha 3']);
check('una sola cancha sin nombre = sede única sin nombre', calendario_canchas_desde_formulario(['num_canchas' => '1', 'canchas' => ['']]), []);
check('una sola cancha con nombre', calendario_canchas_desde_formulario(['num_canchas' => '1', 'canchas' => ['Estadio']]), ['Estadio']);
check('si la cantidad sube y faltan casillas, se completan', calendario_canchas_desde_formulario(['num_canchas' => '2', 'canchas' => ['A']]), ['A', 'Cancha 2']);
check('si la cantidad baja, sobran casillas y se ignoran', calendario_canchas_desde_formulario(['num_canchas' => '1', 'canchas' => ['A', 'B']]), ['A']);
check('nombres repetidos se numeran', calendario_canchas_desde_formulario(['num_canchas' => '2', 'canchas' => ['Sintética', 'Sintética']]), ['Sintética', 'Sintética 2']);
check('cantidad fuera de rango se limita', count(calendario_canchas_desde_formulario(['num_canchas' => '99', 'canchas' => []])), CANCHAS_MAXIMO);
check('formato viejo con comas sigue funcionando', calendario_canchas_desde_formulario(['canchas' => 'Cancha 1, Cancha 2']), ['Cancha 1', 'Cancha 2']);

// ---------------------------------------------------------------------------
// Vista Calendario de Encuentros
// ---------------------------------------------------------------------------
check('mes válido se respeta', calendario_mes_valido('2026-02', '2026-11-24'), '2026-02');
check('mes vacío → mes de hoy', calendario_mes_valido('', '2026-11-24'), '2026-11');
check('mes 13 inválido → mes de hoy', calendario_mes_valido('2026-13', '2026-11-24'), '2026-11');
check('basura → mes de hoy', calendario_mes_valido("2026-11' OR 1=1", '2026-11-24'), '2026-11');
check('año absurdo → mes de hoy', calendario_mes_valido('1900-01', '2026-11-24'), '2026-11');

$cal = calendario_mes_cuadricula('2026-11', [
    ['id' => 1, 'fecha' => '2026-11-22', 'hora' => '10:00', 'jornada' => 13],
    ['id' => 2, 'fecha' => '2026-11-22', 'hora' => '08:00', 'jornada' => 13],
    ['id' => 3, 'fecha' => '2026-12-01', 'hora' => '08:00', 'jornada' => 14],
    ['id' => 4, 'fecha' => '', 'hora' => '', 'jornada' => 0],
], '2026-11-24');
check('nov 2026: título', $cal['titulo'], 'Noviembre 2026');
check('nov 2026: mes anterior y siguiente', [$cal['anterior'], $cal['siguiente']], ['2026-10', '2026-12']);
check('nov 2026 empieza el lunes 26 oct (1 nov es domingo)', $cal['semanas'][0][0]['fecha'], '2026-10-26');
check('nov 2026: 6 semanas de 7 días', [count($cal['semanas']), count($cal['semanas'][5])], [6, 7]);
check('termina el domingo 6 dic', $cal['semanas'][5][6]['fecha'], '2026-12-06');
$dia22 = null; $dia24 = null; $dia1dic = null;
foreach ($cal['semanas'] as $sem) { foreach ($sem as $d) {
    if ($d['fecha'] === '2026-11-22') { $dia22 = $d; }
    if ($d['fecha'] === '2026-11-24') { $dia24 = $d; }
    if ($d['fecha'] === '2026-12-01') { $dia1dic = $d; }
} }
check('22 nov: dos encuentros ordenados por hora', array_column($dia22['partidos'], 'id'), [2, 1]);
check('22 nov: jornada 13 y es fin de semana', [$dia22['jornadas'], $dia22['finDeSemana']], [[13], true]);
check('24 nov es hoy', $dia24['esHoy'], true);
check('1 dic aparece pero fuera del mes', [$dia1dic['delMes'], count($dia1dic['partidos'])], [false, 1]);
check('total del mes no cuenta diciembre', $cal['totalMes'], 2);
check('encuentros sin fecha se cuentan aparte', $cal['sinFecha'], 1);
check('siglas: Promoción 47', calendario_siglas_equipo('Promoción 47'), 'P47');
check('siglas: Deportivo Norte', calendario_siglas_equipo('Deportivo Norte'), 'DN');
check('siglas: Comunicaciones', calendario_siglas_equipo('Comunicaciones'), 'COM');
check('siglas: ignora "de"', calendario_siglas_equipo('Unión de Mixco'), 'UM');
check('siglas: con acento', calendario_siglas_equipo('águilas'), 'ÁGU');
check('siglas: vacío', calendario_siglas_equipo('  '), '?');
$feb = calendario_mes_cuadricula('2027-02', [], '2026-11-24');
check('feb 2027 (empieza lunes): 4 semanas exactas', [count($feb['semanas']), $feb['semanas'][0][0]['fecha']], [4, '2027-02-01']);

// ---------------------------------------------------------------------------
// Limpieza de tarjetas (borrón y cuenta nueva)
// ---------------------------------------------------------------------------
$tCorte = ['deporte' => 'futbol', 'amarillas_para_suspension' => 3, 'partidos_suspension_amarillas' => 1, 'partidos_suspension_roja' => 1];
// Equipo 1 juega 6 partidos (uno por semana); el 2 es su rival. Jugador 10 es del equipo 1.
$pCorte = [];
foreach (['2026-10-03', '2026-10-10', '2026-10-17', '2026-10-24', '2026-10-31', '2026-11-07'] as $i => $f) {
    $pCorte[] = ['id' => $i + 1, 'fecha' => $f, 'hora' => '10:00', 'equipo_local' => 1, 'equipo_visitante' => 2];
}
$ev = fn($partido, $tipo, $jug = 10, $eq = 1) => ['tipo' => $tipo, 'partido_id' => $partido, 'jugador_id' => $jug, 'equipo_id' => $eq];
// Dos amarillas antes del corte y una después: sin limpieza serían 3 → suspendido.
$evCorte = [$ev(1, 'amarilla'), $ev(2, 'amarilla'), $ev(5, 'amarilla')];

$sin = disciplina_acumulacion_desde_eventos($evCorte, $tCorte + ['disciplina_cortes' => []], $pCorte);
check('sin limpieza: 3 amarillas', $sin[10]['amarillas'], 3);
$conCorte = $tCorte + ['disciplina_cortes' => [['equipo_id' => null, 'hasta_fecha' => '2026-10-24', 'modo' => 'amarillas']]];
$con = disciplina_acumulacion_desde_eventos($evCorte, $conCorte, $pCorte);
check('con limpieza al 24/10: solo cuenta 1', $con[10]['amarillas'], 1);
check('sin limpieza la 3ª amarilla suspende', count(disciplina_castigos_desde_eventos($evCorte, $tCorte + ['disciplina_cortes' => []], $pCorte)[10] ?? []), 1);
check('con limpieza la 3ª ya no suspende', count(disciplina_castigos_desde_eventos($evCorte, $conCorte, $pCorte)[10] ?? []), 0);

// La limpieza de OTRO equipo no lo toca.
$otroEq = $tCorte + ['disciplina_cortes' => [['equipo_id' => 2, 'hasta_fecha' => '2026-10-24', 'modo' => 'amarillas']]];
check('limpieza de otro equipo no aplica', disciplina_acumulacion_desde_eventos($evCorte, $otroEq, $pCorte)[10]['amarillas'], 3);
$suEq = $tCorte + ['disciplina_cortes' => [['equipo_id' => 1, 'hasta_fecha' => '2026-10-24', 'modo' => 'amarillas']]];
check('limpieza de su equipo sí aplica', disciplina_acumulacion_desde_eventos($evCorte, $suEq, $pCorte)[10]['amarillas'], 1);

// Roja el 24/10 (último partido antes del corte): suspende el partido del 31/10.
$evRoja = [$ev(4, 'roja')];
$jugCorte = [10 => ['id' => 10, 'equipo_id' => 1, 'nombre' => 'X']];
$castSolo = disciplina_castigos_desde_eventos($evRoja, $conCorte, $pCorte);
check('modo amarillas: la roja de antes se cumple', array_keys(disciplina_suspendidos_desde_castigos($castSolo, $pCorte[4], $pCorte, $jugCorte)), [10]);
$todo = $tCorte + ['disciplina_cortes' => [['equipo_id' => null, 'hasta_fecha' => '2026-10-24', 'modo' => 'todo']]];
$castTodo = disciplina_castigos_desde_eventos($evRoja, $todo, $pCorte);
check('modo todo: la suspensión pendiente se perdona', disciplina_suspendidos_desde_castigos($castTodo, $pCorte[4], $pCorte, $jugCorte), []);
// Tarjetas después del corte siguen funcionando normal.
check('después del corte una roja sí suspende', count(disciplina_castigos_desde_eventos([$ev(5, 'roja')], $todo, $pCorte)[10] ?? []), 1);
// Se toma la limpieza más reciente.
$dos = $tCorte + ['disciplina_cortes' => [['equipo_id' => null, 'hasta_fecha' => '2026-10-10', 'modo' => 'amarillas'], ['equipo_id' => 1, 'hasta_fecha' => '2026-10-24', 'modo' => 'amarillas']]];
check('vale la limpieza más reciente', disciplina_acumulacion_desde_eventos($evCorte, $dos, $pCorte)[10]['amarillas'], 1);
check('clave de corte', disciplina_corte_clave([['equipo_id' => null, 'hasta_fecha' => '2026-10-24', 'modo' => 'todo']], 1, true), '2026-10-24 ~');

// ---------------------------------------------------------------------------
// Partidos de ubicación (5.º al 8.º, etc.)
// ---------------------------------------------------------------------------
$pUb = [
    ['id' => 1, 'fase' => 'grupos', 'jornada' => 1, 'equipo_local' => 1, 'equipo_visitante' => 2, 'fecha' => '2026-11-01', 'hora' => '10:00', 'estado' => 'jugado', 'marcador_local' => 1, 'marcador_visitante' => 0],
    ['id' => 2, 'fase' => 'ubicacion', 'etiqueta' => 'Partido A (5.º vs 8.º)', 'jornada' => 2, 'equipo_local' => 1, 'equipo_visitante' => 2, 'fecha' => '2026-12-05', 'hora' => '15:00', 'estado' => 'jugado', 'marcador_local' => 0, 'marcador_visitante' => 5],
];
check('ubicación se ofrece en el panel aunque no haya', fases_con_ubicacion(['semifinal', 'final'], [], true), ['semifinal', 'final', 'ubicacion']);
check('en la página pública solo si ya hay alguno', fases_con_ubicacion(['semifinal', 'final'], [], false), ['semifinal', 'final']);
check('público con partidos de ubicación', fases_con_ubicacion(['semifinal', 'final'], $pUb, false), ['semifinal', 'final', 'ubicacion']);
check('liga sin fase final: nada', fases_con_ubicacion([], $pUb, true), []);
check('nombre propio del partido', partido_nombre_fase($pUb[1]), 'Partido A (5.º vs 8.º)');
check('sin nombre: el de la fase', partido_nombre_fase(['fase' => 'semifinal', 'etiqueta' => '']), 'Semifinal');
check('temporada regular: vacío', partido_nombre_fase($pUb[0]), '');
$tablaUb = calcular_tabla([['id' => 1, 'nombre' => 'A'], ['id' => 2, 'nombre' => 'B']], $pUb, ['puntos_victoria' => 3, 'puntos_empate' => 1, 'puntos_derrota' => 0]);
$ptsUb = []; foreach ($tablaUb as $f) { $ptsUb[(int) ($f['equipo']['id'] ?? $f['id'] ?? 0)] = [(int) $f['pts'] ?? 0, (int) ($f['gf'] ?? 0)]; }
check('el 0-5 de ubicación no suma a la tabla', $ptsUb[2][0] ?? null, 0);

// ---------------------------------------------------------------------------
// Mensaje del día (fases finales)
// ---------------------------------------------------------------------------
$txtDia = mensaje_dia(['nombre' => 'Liga Exalumnos'], '2026-12-05', [
    ['fecha' => '2026-12-05', 'hora' => '15:00', 'cancha' => 'Gimnasio', 'local' => 'Promoción 47', 'visitante' => 'Promoción 40', 'etapa' => 'Partido A (5.º vs 8.º)', 'avisos' => []],
    ['fecha' => '2026-12-05', 'hora' => '17:00', 'cancha' => 'Gimnasio', 'local' => 'Promoción 48', 'visitante' => 'Promoción 58', 'etapa' => 'Semifinal', 'avisos' => ['NO JUEGA: X (Promoción 48) — roja']],
]);
check('mensaje del día: título con la fecha', str_starts_with($txtDia, '*ENCUENTROS DEL SÁBADO 05 DIC* — Liga Exalumnos'), true);
check('mensaje del día: nombre del partido A', str_contains($txtDia, "🏆 _Partido A (5.º vs 8.º)_\nPromoción 47  vs  Promoción 40"), true);
check('mensaje del día: semifinal con su aviso', str_contains($txtDia, "🏆 _Semifinal_\nPromoción 48  vs  Promoción 58\n  17:00 · Gimnasio\n  NO JUEGA"), true);
check('mensaje de jornada sin cambios', str_starts_with(mensaje_jornada(['nombre' => 'L'], 3, []), '*JORNADA 3* — L'), true);
$pVig = [['id' => 1, 'fecha' => '2026-11-29'], ['id' => 2, 'fecha' => '2026-12-05']];
$sVig = [['jugador_id' => 7, 'partido_id' => 1, 'monto' => 20], ['jugador_id' => 7, 'partido_id' => 2, 'monto' => 35], ['jugador_id' => 8, 'partido_id' => 99, 'monto' => 10]];
check('multa de días anteriores sí se cobra, la del mismo día no', sanciones_filtrar_vigentes_antes_de($sVig, $pVig, '2026-12-05')[7]['total'] ?? null, 20.0);
check('multa de partido no encontrado se cobra', isset(sanciones_filtrar_vigentes_antes_de($sVig, $pVig, '2026-12-05')[8]), true);

// ---------------------------------------------------------------------------
// Nombre de un encuentro en cualquier pantalla (nunca "Jornada N" en fase final)
// ---------------------------------------------------------------------------
check('temporada regular: Jornada N', partido_etiqueta(['fase' => 'grupos', 'jornada' => 7]), 'Jornada 7');
check('semifinal con jornada interna 16: Semifinal', partido_etiqueta(['fase' => 'semifinal', 'jornada' => 16]), 'Semifinal');
check('final', partido_etiqueta(['fase' => 'final', 'jornada' => 17, 'etiqueta' => '']), 'Final');
check('ubicación con nombre propio', partido_etiqueta(['fase' => 'ubicacion', 'jornada' => 16, 'etiqueta' => 'Partido A cuadrangular']), 'Partido A cuadrangular');
check('sin fase (datos viejos) = temporada regular', partido_etiqueta(['jornada' => 3]), 'Jornada 3');

// ---------------------------------------------------------------------------
// Penales en fases finales
// ---------------------------------------------------------------------------
$semiPen = ['fase' => 'semifinal', 'estado' => 'jugado', 'equipo_local' => 1, 'equipo_visitante' => 2, 'marcador_local' => 2, 'marcador_visitante' => 2, 'penales_local' => 3, 'penales_visitante' => 4];
check('empate con penales: gana el visitante', partido_ganador_lado($semiPen), 'visitante');
check('texto del resultado', partido_resultado_texto($semiPen), '2 - 2 (3-4 pen.)');
check('empate sin penales: sin ganador', partido_ganador_lado(['fase' => 'semifinal', 'marcador_local' => 1, 'marcador_visitante' => 1]), null);
check('si no fue empate mandan los goles (penales ignorados)', partido_ganador_lado(['fase' => 'final', 'marcador_local' => 3, 'marcador_visitante' => 1, 'penales_local' => 0, 'penales_visitante' => 5]), 'local');
check('penales en temporada regular no cuentan', partido_penales(['fase' => 'grupos', 'marcador_local' => 1, 'marcador_visitante' => 1, 'penales_local' => 5, 'penales_visitante' => 4]), null);
check('ubicación (5.º lugar) también por penales', partido_ganador_lado(['fase' => 'ubicacion', 'marcador_local' => 0, 'marcador_visitante' => 0, 'penales_local' => 5, 'penales_visitante' => 4]), 'local');
$eqPen = [1 => ['id' => 1, 'nombre' => 'A'], 2 => ['id' => 2, 'nombre' => 'B']];
$resPen = eliminacion_resultado_ronda([$semiPen + ['id' => 9]], 'semifinal', $eqPen);
check('cuadro: pasa el ganador de los penales', [array_column($resPen['ganadores'], 'nombre'), $resPen['empatados']], [['B'], []]);
check('podio: campeón por penales en la final', array_column(podio_ganador_y_perdedor(['fase' => 'final'] + $semiPen, $eqPen), 'nombre'), ['B', 'A']);

// ---------------------------------------------------------------------------
echo "\n== Casos límite del torneo ==\n";
$fut = ['deporte' => 'futbol', 'permite_empates' => false];
check('fútbol sin empates: en grupos no se cierra un empate', partido_empate_permitido($fut, ['fase' => 'grupos']), false);
check('fútbol sin empates: en semifinal sí (luego penales)', partido_empate_permitido($fut, ['fase' => 'semifinal']), true);
check('basketball: empate en final no', partido_empate_permitido(['deporte' => 'basketball', 'permite_empates' => false], ['fase' => 'final']), false);
check('copa que permite empates: siempre', partido_empate_permitido(['deporte' => 'futbol', 'permite_empates' => true], ['fase' => 'grupos']), true);

$eqs = [1 => ['id' => 1, 'nombre' => 'A'], 2 => ['id' => 2, 'nombre' => 'B'], 3 => ['id' => 3, 'nombre' => 'C'], 4 => ['id' => 4, 'nombre' => 'D']];
$tq = ['fases_playoff' => ['semifinal', 'tercer_lugar', 'final']];
$semi1 = ['id' => 1, 'fase' => 'semifinal', 'equipo_local' => 1, 'equipo_visitante' => 4, 'estado' => 'jugado', 'marcador_local' => 1, 'marcador_visitante' => 2, 'fecha' => '2026-12-05', 'hora' => '17:00'];
$semi2 = ['id' => 2, 'fase' => 'semifinal', 'equipo_local' => 2, 'equipo_visitante' => 3, 'estado' => 'jugado', 'marcador_local' => 3, 'marcador_visitante' => 0, 'fecha' => '2026-12-05', 'hora' => '18:00'];
$final = ['id' => 3, 'fase' => 'final', 'equipo_local' => 1, 'equipo_visitante' => 2, 'estado' => 'programado', 'fecha' => '2026-12-13', 'hora' => '19:00'];
$tercero = ['id' => 4, 'fase' => 'tercer_lugar', 'equipo_local' => 4, 'equipo_visitante' => 3, 'estado' => 'programado', 'fecha' => '2026-12-13', 'hora' => '17:00'];
$des = eliminacion_cruces_desactualizados($tq, [$semi1, $semi2, $final, $tercero], $eqs);
check('semifinal corregida: detecta final y tercer lugar', array_map(fn($r) => $r['fase'], $des), ['tercer_lugar', 'final']);
check('final: entra D en lugar de A', [$des[1]['cambios'][0]['sale']['nombre'], $des[1]['cambios'][0]['entra']['nombre']], ['A', 'D']);
check('tercer lugar: entra A en lugar de D', [$des[0]['cambios'][0]['sale']['nombre'], $des[0]['cambios'][0]['entra']['nombre']], ['D', 'A']);
$finalBien = array_merge($final, ['equipo_local' => 4]);
$tercBien = array_merge($tercero, ['equipo_local' => 1]);
check('cuadro al día: nada que corregir', eliminacion_cruces_desactualizados($tq, [$semi1, $semi2, $finalBien, $tercBien], $eqs), []);
$semiPen = array_merge($semi1, ['marcador_local' => 1, 'marcador_visitante' => 1, 'penales_local' => 5, 'penales_visitante' => 4]);
check('penales cuentan para saber quién pasó', count(eliminacion_cruces_desactualizados($tq, [$semiPen, $semi2, $final, $tercero], $eqs)), 0);

$ch = partidos_choques_horario([
    ['equipo_local' => 1, 'equipo_visitante' => 2, 'fecha' => '2026-12-13', 'hora' => '19:00', 'cancha' => 'Central', 'estado' => 'programado'],
    ['equipo_local' => 1, 'equipo_visitante' => 3, 'fecha' => '2026-12-13', 'hora' => '19:00', 'cancha' => 'central ', 'estado' => 'programado'],
    ['equipo_local' => 3, 'equipo_visitante' => 4, 'fecha' => '2026-12-13', 'hora' => '20:00', 'cancha' => 'Central', 'estado' => 'programado'],
], $eqs);
check('choque: mismo equipo y misma cancha a la misma hora', count($ch), 2);
check('choque: sin horas iguales no hay aviso', partidos_choques_horario([
    ['equipo_local' => 1, 'equipo_visitante' => 2, 'fecha' => '2026-12-13', 'hora' => '19:00', 'cancha' => 'Central', 'estado' => 'programado'],
    ['equipo_local' => 3, 'equipo_visitante' => 4, 'fecha' => '2026-12-13', 'hora' => '19:00', 'cancha' => 'Norte', 'estado' => 'programado'],
], $eqs), []);

echo "\n== Portería menos vencida: quiénes compiten ==\n";
$rk = [['equipo' => ['id' => 7]], ['equipo' => ['id' => 1]], ['equipo' => ['id' => 3]]];
$tb = [['equipo' => ['id' => 1]], ['equipo' => ['id' => 2]], ['equipo' => ['id' => 3]], ['equipo' => ['id' => 4]], ['equipo' => ['id' => 7]]];
check('alcance 0: compiten todos', count(porteria_filtrar_alcance($rk, ['porteria_alcance' => 0], $tb)), 3);
check('alcance 4: el 5.º de la tabla queda fuera aunque reciba menos', array_map(fn($r) => $r['equipo']['id'], porteria_filtrar_alcance($rk, ['porteria_alcance' => 4], $tb)), [1, 3]);

echo "\n============================\n";
printf("%d pruebas, %d fallos\n", $pruebas, $fallos);
echo $fallos === 0 ? "TODAS LAS PRUEBAS PASARON\n" : "HAY FALLOS - revisar antes de desplegar\n";
exit($fallos === 0 ? 0 : 1);
