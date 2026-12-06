<?php
declare(strict_types=1);

/**
 * Armado del calendario a partir de los días que se juegan.
 *
 * El generador anterior repartía una ronda por jornada y una jornada por fecha: con 16
 * equipos salían 8 partidos el mismo día, que es imposible si solo tienes cuatro canchas
 * y un sábado. Este arma el calendario al revés, desde la realidad de la cancha: el
 * organizador dice qué días juega y cuántos partidos caben en cada uno, y de ahí salen
 * las jornadas, las fechas, las horas y las canchas.
 *
 * El caso que motivó todo esto: sábado 4 partidos y domingo 5, o sea 9 por fin de semana,
 * cuando una ronda de 16 equipos son 8. Ese noveno cupo se llena ADELANTANDO un partido
 * de las últimas rondas del torneo.
 *
 * Por qué de las ÚLTIMAS rondas y no de cualquier lado: cada ronda del round-robin es un
 * emparejamiento perfecto, o sea que cubre a los 16 equipos exactamente una vez. Si los
 * adelantos de las primeras 8 jornadas salen todos de la última ronda, esos 8 partidos
 * tocan a los 16 equipos una sola vez cada uno — el reparto sale parejo solo, sin llevar
 * ninguna cuenta. Y como los dos equipos del partido adelantado ya juegan en la ronda de
 * esa jornada, siempre se les puede poner su partido normal el primer día y el adelantado
 * el último, que es justo lo que se necesita.
 */

/**
 * Días de la semana, indexados como los devuelve date('w'): 0 = domingo.
 */
const CALENDARIO_DIAS = [
    1 => 'Lunes',
    2 => 'Martes',
    3 => 'Miércoles',
    4 => 'Jueves',
    5 => 'Viernes',
    6 => 'Sábado',
    0 => 'Domingo',
];

/**
 * Tope de semanas que se pueden saltar seguidas buscando una fecha libre. Sin esto, una
 * lista de fechas excluidas mal cargada dejaría el generador dando vueltas para siempre.
 */
const CALENDARIO_MAX_SALTOS = 52;

/**
 * Cuántos órdenes distintos se prueban al armar cada jornada, buscando que juegue la mayor
 * cantidad posible de equipos. Se corta antes en cuanto se alcanza el máximo teórico, que
 * es lo normal, así que el costo real es de uno o dos intentos por jornada.
 */
const CALENDARIO_INTENTOS_EMPAREJAR = 40;

/**
 * Reparte el fixture en jornadas que llenen el cupo de cada fin de semana.
 *
 * @param array<int> $equipoIds
 * @param int $vueltas 1 = solo ida, 2 = ida y vuelta.
 * @param int $cupoPorJornada Partidos que caben en total en un fin de semana.
 * @param int|null $semilla Para el sorteo de los adelantados. null = aleatorio de verdad.
 * @return array<int, array{principal: array, adelantados: array}>
 */
/** Cuántos planes distintos se prueban antes de quedarse con el mejor. */
const CALENDARIO_PLANES_A_PROBAR = 6;

/**
 * Arma el plan de jornadas y se queda con el más justo de varios intentos.
 *
 * Repartir bien es un tira y afloja: forzar que todos doblen la misma cantidad de veces
 * puede dejar un residuo feo al final y costar un fin de semana extra — que es justo lo
 * que no sobra cuando hay fecha de cierre. Así que en vez de imponer un criterio se
 * arman varios planes (con y sin equilibrio de dobletes, con distintos sorteos) y se
 * elige por orden: menos jornadas, menos equipos sin jugar, y carga más pareja.
 *
 * @param array<int> $equipoIds
 * @param array<int, array{0:int, 1:int}> $yaProgramados Cruces que no hay que volver a crear.
 */
function calendario_plan_jornadas(array $equipoIds, int $vueltas, int|array $cupoPorJornada, ?int $semilla = null, ?array $rondasPrearmadas = null, array $yaProgramados = [], array $doblesPrevios = []): array
{
    $mejor = null;
    $mejorPunt = null;

    foreach ([true, false] as $balancear) {
        for ($i = 0; $i < CALENDARIO_PLANES_A_PROBAR; $i++) {
            $plan = calendario_plan_intento(
                $equipoIds,
                $vueltas,
                $cupoPorJornada,
                $semilla === null ? null : $semilla + $i,
                $rondasPrearmadas,
                $yaProgramados,
                $balancear,
                $doblesPrevios
            );
            if (empty($plan)) {
                continue;
            }

            $punt = calendario_puntuar_plan($plan, $equipoIds, $doblesPrevios);
            if ($mejorPunt === null || $punt < $mejorPunt) {
                $mejorPunt = $punt;
                $mejor = $plan;
            }
        }
    }

    // Con fecha de cierre el cupo viene como lista: una entrada por jornada que cabe antes
    // de la liguilla. El llenado jornada por jornada no mira hacia adelante y, al continuar
    // un calendario, puede pasarse de jornadas o dejar a un equipo doblando un fin de
    // semana y descansando otro cuando podía jugar todos (pasó en Somos Hall: la 30 y la 40
    // doblaron en la jornada 10 y descansaron en la 14). Primero se intenta el reparto
    // exacto: todos juegan cada fin de semana y solo doblan los que no tienen otra.
    if ($mejor !== null && is_array($cupoPorJornada) && count($cupoPorJornada) >= 1) {
        $J = count($cupoPorJornada);
        $techo = max(array_map('intval', $cupoPorJornada));
        $cruces = [];
        $pend = [];
        foreach ($mejor as $jornada) {
            foreach (array_merge($jornada['principal'], $jornada['adelantados']) as [$a, $b]) {
                $cruces[] = [(int) $a, (int) $b];
                $pend[(int) $a] = ($pend[(int) $a] ?? 0) + 1;
                $pend[(int) $b] = ($pend[(int) $b] ?? 0) + 1;
            }
        }
        $descansosMinimos = 0;
        foreach ($equipoIds as $eq) {
            $descansosMinimos += max(0, $J - ($pend[(int) $eq] ?? 0));
        }
        if (count($mejor) > $J || calendario_plan_descansos($mejor, $equipoIds) > $descansosMinimos) {
            $exacto = calendario_plan_exacto($cruces, $J, $techo);
            if (!empty($exacto)) {
                $plan = [];
                foreach ($exacto as $lista) {
                    if (!empty($lista)) {
                        $plan[] = calendario_jornada_desde_cruces($lista);
                    }
                }
                usort($plan, fn($x, $y) => (count($y['principal']) + count($y['adelantados'])) <=> (count($x['principal']) + count($x['adelantados'])));
                return $plan;
            }
        }
    }

    // Si no hubo reparto exacto y el plan se pasó de jornadas, se reacomoda de forma
    // aproximada (ver calendario_plan_ajustar) en vez de dejar una jornada extra.
    if ($mejor !== null && is_array($cupoPorJornada) && count($mejor) > count($cupoPorJornada)) {
        $techo = max(array_map('intval', $cupoPorJornada));
        $semillaBase = $semilla === null ? random_int(1, PHP_INT_MAX >> 8) : $semilla;
        // Varios arranques; se queda el que mejor reparte (menos descansos y dobletes).
        $base = $mejor;
        $mejorAjuste = null;
        for ($i = 0; $i < CALENDARIO_AJUSTES_A_PROBAR; $i++) {
            $ajustado = calendario_plan_ajustar($base, array_map('intval', $cupoPorJornada), $techo, $equipoIds, $doblesPrevios, $semillaBase + $i);
            if (!empty($ajustado) && ($mejorAjuste === null || $ajustado['costo'] < $mejorAjuste['costo'])) {
                $mejorAjuste = $ajustado;
            }
        }
        if ($mejorAjuste !== null) {
            $mejor = $mejorAjuste['plan'];
        }
    }

    return $mejor ?? [];
}

/**
 * Convierte la lista de cruces de una jornada al formato del plan: el emparejamiento más
 * grande es la ronda "normal" y lo que sobra son los adelantados (el segundo partido de
 * esos equipos en el fin de semana). Con a lo sumo 2 partidos por equipo y sin ciclos
 * impares, recorrer cada camino o ciclo alternando da exactamente eso.
 *
 * @param array<int, array{0:int,1:int}> $lista
 * @return array{principal: array, adelantados: array}
 */
function calendario_jornada_desde_cruces(array $lista): array
{
    $porEquipo = [];
    foreach ($lista as $k => [$a, $b]) {
        $porEquipo[$a][] = $k;
        $porEquipo[$b][] = $k;
    }
    $color = [];
    // Primero los caminos (arrancando por una punta), después los ciclos.
    $puntas = array_keys(array_filter($porEquipo, fn($l) => count($l) === 1));
    foreach (array_merge($puntas, array_keys($porEquipo)) as $inicio) {
        foreach ($porEquipo[$inicio] as $k0) {
            if (isset($color[$k0])) {
                continue;
            }
            $k = $k0;
            $eq = $inicio;
            $c = 0;
            while ($k !== null && !isset($color[$k])) {
                $color[$k] = $c;
                $c = 1 - $c;
                [$a, $b] = $lista[$k];
                $eq = $a === $eq ? $b : $a;
                $sig = null;
                foreach ($porEquipo[$eq] as $kk) {
                    if (!isset($color[$kk])) {
                        $sig = $kk;
                    }
                }
                $k = $sig;
            }
        }
    }
    $ceros = count(array_filter($color, fn($c) => $c === 0));
    $mayor = $ceros >= count($color) - $ceros ? 0 : 1;
    $principal = [];
    $adelantados = [];
    foreach ($lista as $k => $cruce) {
        if ($color[$k] === $mayor) {
            $principal[] = $cruce;
        } else {
            $adelantados[] = $cruce;
        }
    }
    return ['principal' => $principal, 'adelantados' => $adelantados];
}

/** Pasos máximos de la búsqueda exacta. Con ~40 partidos resuelve en milésimas. */
const CALENDARIO_EXACTO_PASOS = 200000;

/**
 * Arma las jornadas pendientes de forma EXACTA cuando se puede: todos juegan todos los
 * fines de semana y solo doblan los que no tienen otra (les quedan más partidos que
 * jornadas). Es una búsqueda con vuelta atrás con un tope de pasos; si no encuentra
 * solución dentro del tope, devuelve [] y se usa el reacomodo aproximado.
 *
 * Reglas por equipo, con d = partidos pendientes y J = jornadas:
 *   - d >= J: juega TODAS las jornadas y dobla exactamente d - J veces (nunca 3).
 *   - d <  J: juega a lo sumo una vez por jornada y descansa J - d (no puede evitarlo).
 * Y por jornada: no pasar del cupo, y que los que doblan puedan ir en días distintos.
 *
 * @param array<int, array{0:int,1:int}> $cruces
 * @return array<int, array<int, array{0:int,1:int}>> Cruces por jornada, o [] si no se logró.
 */
function calendario_plan_exacto(array $cruces, int $J, int $techo, int $presupuesto = CALENDARIO_EXACTO_PASOS): array
{
    $n = count($cruces);
    if ($J < 1 || $n === 0 || $n > $J * $techo) {
        return [];
    }
    $pend = [];
    $incid = [];
    foreach ($cruces as $k => [$a, $b]) {
        $pend[$a] = ($pend[$a] ?? 0) + 1;
        $pend[$b] = ($pend[$b] ?? 0) + 1;
        $incid[$a][] = $k;
        $incid[$b][] = $k;
    }
    $dobla = [];   // dobletes que le tocan
    $maxPorJ = []; // máximo de partidos por jornada
    foreach ($pend as $eq => $d) {
        $dobla[$eq] = max(0, $d - $J);
        $maxPorJ[$eq] = $d > $J ? 2 : 1;
        if ($d > 2 * $J) {
            return []; // ni doblando todas alcanza
        }
    }

    $cnt = [];      // [eq][j] partidos
    $dobles = [];   // dobletes usados
    $vacias = [];   // jornadas donde todavía no juega
    $resta = $pend; // partidos sin asignar
    foreach ($pend as $eq => $d) {
        $cnt[$eq] = array_fill(0, $J, 0);
        $dobles[$eq] = 0;
        $vacias[$eq] = $J;
    }
    $porJornada = array_fill(0, $J, 0);
    $asig = array_fill(0, $n, -1);
    $pasos = 0;

    // ¿Puede el equipo $eq recibir un partido más en la jornada $j?
    $puede = function (int $eq, int $j) use (&$cnt, &$dobles, &$dobla, &$maxPorJ): bool {
        $c = $cnt[$eq][$j];
        if ($c >= $maxPorJ[$eq]) {
            return false;
        }
        return $c === 0 || $dobles[$eq] < $dobla[$eq];
    };
    // Tras asignar, ¿le siguen alcanzando los partidos para cubrir sus jornadas vacías?
    $viable = function (int $eq) use (&$resta, &$vacias, &$pend, $J): bool {
        if ($pend[$eq] >= $J) {
            return $resta[$eq] >= $vacias[$eq];
        }
        return true;
    };
    $poner = function (int $k, int $j, int $signo) use (&$cruces, &$cnt, &$dobles, &$vacias, &$resta, &$porJornada, &$asig): void {
        foreach ($cruces[$k] as $eq) {
            if ($signo > 0) {
                if ($cnt[$eq][$j] === 0) { $vacias[$eq]--; } else { $dobles[$eq]++; }
                $cnt[$eq][$j]++;
                $resta[$eq]--;
            } else {
                $cnt[$eq][$j]--;
                if ($cnt[$eq][$j] === 0) { $vacias[$eq]++; } else { $dobles[$eq]--; }
                $resta[$eq]++;
            }
        }
        $porJornada[$j] += $signo;
        $asig[$k] = $signo > 0 ? $j : -1;
    };
    // Sin ciclos impares en la jornada (alguien jugaría dos veces el mismo día).
    $sinCicloImpar = function (int $j) use (&$asig, &$cruces): bool {
        $vec = [];
        foreach ($asig as $k => $jj) {
            if ($jj === $j) {
                [$a, $b] = $cruces[$k];
                $vec[$a][] = $b;
                $vec[$b][] = $a;
            }
        }
        $visto = [];
        foreach ($vec as $eq => $_) {
            if (isset($visto[$eq])) { continue; }
            $pila = [$eq]; $visto[$eq] = true; $nodos = 0; $ciclo = true;
            while ($pila) {
                $x = array_pop($pila); $nodos++;
                if (count($vec[$x]) !== 2) { $ciclo = false; }
                foreach ($vec[$x] as $y) {
                    if (!isset($visto[$y])) { $visto[$y] = true; $pila[] = $y; }
                }
            }
            if ($ciclo && $nodos % 2 === 1) { return false; }
        }
        return true;
    };

    $buscar = function (int $faltan) use (&$buscar, &$asig, &$cruces, &$porJornada, &$pasos, $presupuesto, $J, $techo, $puede, $viable, $poner, $sinCicloImpar, &$cnt): bool {
        if ($faltan === 0) {
            for ($j = 0; $j < $J; $j++) {
                if (!$sinCicloImpar($j)) { return false; }
            }
            return true;
        }
        if (++$pasos > $presupuesto) {
            return false;
        }
        // El cruce con menos jornadas posibles primero.
        $mejorK = -1; $mejorOps = null;
        foreach ($asig as $k => $jj) {
            if ($jj !== -1) { continue; }
            [$a, $b] = $cruces[$k];
            $ops = [];
            for ($j = 0; $j < $J; $j++) {
                if ($porJornada[$j] < $techo && $puede($a, $j) && $puede($b, $j)) { $ops[] = $j; }
            }
            if ($mejorOps === null || count($ops) < count($mejorOps)) {
                $mejorK = $k; $mejorOps = $ops;
                if (count($ops) <= 1) { break; }
            }
        }
        if (empty($mejorOps)) {
            return false;
        }
        [$a, $b] = $cruces[$mejorK];
        // Primero donde ninguno de los dos juega todavía, y la jornada menos cargada.
        usort($mejorOps, fn($x, $y) => [$cnt[$a][$x] + $cnt[$b][$x], $porJornada[$x]] <=> [$cnt[$a][$y] + $cnt[$b][$y], $porJornada[$y]]);
        foreach ($mejorOps as $j) {
            $poner($mejorK, $j, 1);
            if ($viable($a) && $viable($b) && $buscar($faltan - 1)) {
                return true;
            }
            $poner($mejorK, $j, -1);
            if ($pasos > $presupuesto) { return false; }
        }
        return false;
    };

    if (!$buscar($n)) {
        return [];
    }
    $salida = array_fill(0, $J, []);
    foreach ($asig as $k => $j) {
        $salida[$j][] = $cruces[$k];
    }
    return $salida;
}


/** Descansos que el plan obliga: equipos que no juegan una jornada, sumados. */
function calendario_plan_descansos(array $plan, array $equipoIds): int
{
    $total = 0;
    foreach ($plan as $jornada) {
        $juegan = [];
        foreach (array_merge($jornada['principal'], $jornada['adelantados']) as [$a, $b]) {
            $juegan[(int) $a] = true;
            $juegan[(int) $b] = true;
        }
        $total += count($equipoIds) - count($juegan);
    }
    return $total;
}

/** Arranques distintos que se prueban al reacomodar un plan que se pasó de jornadas. */
const CALENDARIO_AJUSTES_A_PROBAR = 8;

/** Movimientos por arranque. Con ~40 partidos y 5 jornadas sobra; tarda milisegundos. */
const CALENDARIO_AJUSTE_PASOS = 15000;

/**
 * Reacomoda los partidos pendientes para que entren EXACTO en las jornadas disponibles.
 *
 * El llenado normal arma una jornada a la vez y no mira hacia adelante. Con un fixture
 * intacto no importa (cada ronda cubre a todos los equipos), pero al CONTINUAR un
 * calendario los cruces que sobran ya no forman rondas completas: lo que se elige en las
 * primeras jornadas deja al final cruces que se pisan entre sí, y aparece una jornada de
 * más con 2 o 3 partidos sueltos que empuja la liguilla después de la fecha de cierre.
 * Pasó con Somos Hall: 41 partidos que cabían en 5 fines de semana salían en 6.
 *
 * Aquí se ve el plan completo de una vez. Cada partido tiene una jornada asignada y se
 * prueban cambios (mover un partido a otra jornada o intercambiar dos) quedándose con los
 * que no empeoran. Reglas duras, que tienen que quedar en cero:
 *   - nadie juega más de 2 veces en un fin de semana;
 *   - los que juegan dos veces tienen que poder ir en días distintos (sin triángulos);
 *   - ninguna jornada pasa del cupo máximo.
 * Y blandas, que se minimizan: que cada jornada tenga los partidos que le tocan según el
 * reparto parejo, que nadie se quede sin jugar un fin de semana y que los dobletes de la
 * temporada queden repartidos.
 *
 * @param array $plan Plan del llenado normal (se usa de punto de partida).
 * @param array<int> $objetivo Partidos que debería llevar cada jornada.
 * @param int $techo Máximo de partidos que caben en una jornada.
 * @return array{plan: array, costo: int}|array El plan (mismo formato) y su costo blando, o [] si no se logró cumplir las reglas duras.
 */
function calendario_plan_ajustar(array $plan, array $objetivo, int $techo, array $equipoIds, array $doblesPrevios, int $semilla): array
{
    $J = count($objetivo);
    if ($J < 1) {
        return [];
    }
    $mt = new \Random\Randomizer(new \Random\Engine\Mt19937($semilla));

    // Todos los cruces del plan, con la jornada que les toca. Lo que estaba en jornadas de
    // más se reparte al azar entre las que sí hay.
    $cruces = [];
    $en = [];
    foreach ($plan as $j => $jornada) {
        foreach (array_merge($jornada['principal'], $jornada['adelantados']) as $c) {
            $cruces[] = [(int) $c[0], (int) $c[1]];
            $en[] = $j < $J ? $j : $mt->getInt(0, $J - 1);
        }
    }
    $n = count($cruces);
    if ($n === 0 || $n > $J * $techo) {
        return [];
    }

    $previos = [];
    foreach ($equipoIds as $eq) {
        $previos[(int) $eq] = (int) ($doblesPrevios[(int) $eq] ?? $doblesPrevios[(string) $eq] ?? 0);
    }

    $miembros = array_fill(0, $J, []);
    foreach ($en as $k => $j) {
        $miembros[$j][$k] = true;
    }

    $evaluar = function (int $j) use (&$miembros, $cruces, $objetivo, $techo, $equipoIds): array {
        $grado = [];
        $vecinos = [];
        foreach (array_keys($miembros[$j]) as $k) {
            [$a, $b] = $cruces[$k];
            $grado[$a] = ($grado[$a] ?? 0) + 1;
            $grado[$b] = ($grado[$b] ?? 0) + 1;
            $vecinos[$a][] = $b;
            $vecinos[$b][] = $a;
        }
        $duro = 0;
        foreach ($grado as $g) {
            if ($g > 2) {
                $duro += $g - 2;
            }
        }
        $cuantos = count($miembros[$j]);
        if ($cuantos > $techo) {
            $duro += $cuantos - $techo;
        }
        // Ciclos impares: con grado <= 2 los componentes son caminos o ciclos. Un ciclo
        // impar obliga a que alguien juegue dos veces el mismo día.
        if ($duro === 0) {
            $visto = [];
            foreach ($grado as $eq => $g) {
                if (isset($visto[$eq])) {
                    continue;
                }
                $pila = [$eq];
                $nodos = 0;
                $sumaGrado = 0;
                $esCiclo = true;
                $visto[$eq] = true;
                while ($pila) {
                    $x = array_pop($pila);
                    $nodos++;
                    $sumaGrado += $grado[$x];
                    if ($grado[$x] !== 2) {
                        $esCiclo = false;
                    }
                    foreach ($vecinos[$x] as $y) {
                        if (!isset($visto[$y])) {
                            $visto[$y] = true;
                            $pila[] = $y;
                        }
                    }
                }
                if ($esCiclo && $nodos % 2 === 1) {
                    $duro++;
                }
            }
        }
        $huecos = count($equipoIds) - count($grado);
        $blando = abs($cuantos - $objetivo[$j]) * 4 + $huecos * 3;
        return [$duro, $blando];
    };

    $dobletes = function () use (&$miembros, $cruces, $previos): int {
        $d = $previos;
        foreach ($miembros as $lista) {
            $g = [];
            foreach (array_keys($lista) as $k) {
                [$a, $b] = $cruces[$k];
                $g[$a] = ($g[$a] ?? 0) + 1;
                $g[$b] = ($g[$b] ?? 0) + 1;
            }
            foreach ($g as $eq => $v) {
                if ($v >= 2) {
                    $d[$eq] = ($d[$eq] ?? 0) + 1;
                }
            }
        }
        return $d === [] ? 0 : max($d) - min($d);
    };

    $costos = [];
    for ($j = 0; $j < $J; $j++) {
        $costos[$j] = $evaluar($j);
    }
    $total = function () use (&$costos, $dobletes): array {
        $duro = 0;
        $blando = 0;
        foreach ($costos as [$d, $b]) {
            $duro += $d;
            $blando += $b;
        }
        return [$duro, $blando + $dobletes()];
    };
    $actual = $total();
    // El recorrido acepta a veces pasos apenas peores, así que se guarda el mejor arreglo
    // visto y es ese el que se devuelve, no donde quedó parado al final.
    $mejorCosto = $actual;
    $mejorEn = $en;

    for ($paso = 0; $paso < CALENDARIO_AJUSTE_PASOS && ($actual[0] > 0 || $actual[1] > 0); $paso++) {
        $k = $mt->getInt(0, $n - 1);
        $origen = $en[$k];
        $destino = $mt->getInt(0, $J - 1);
        if ($destino === $origen) {
            continue;
        }
        // Mitad de las veces se intercambia con un partido del destino (deja los conteos igual).
        $otro = null;
        if (!empty($miembros[$destino]) && $mt->getInt(0, 1) === 1) {
            $llaves = array_keys($miembros[$destino]);
            $otro = $llaves[$mt->getInt(0, count($llaves) - 1)];
        }

        $antes = [$costos[$origen], $costos[$destino]];
        unset($miembros[$origen][$k]);
        $miembros[$destino][$k] = true;
        $en[$k] = $destino;
        if ($otro !== null) {
            unset($miembros[$destino][$otro]);
            $miembros[$origen][$otro] = true;
            $en[$otro] = $origen;
        }
        $costos[$origen] = $evaluar($origen);
        $costos[$destino] = $evaluar($destino);
        $nuevo = $total();

        // Se acepta si no empeora; de vez en cuando también uno apenas peor, para no
        // quedar atascado en un arreglo que ya no se puede mejorar de a un paso.
        $peor = $nuevo[0] > $actual[0] || ($nuevo[0] === $actual[0] && $nuevo[1] > $actual[1]);
        $tolerable = $nuevo[0] <= $actual[0] + 1 && $mt->getInt(0, 99) < 3;
        if (!$peor || $tolerable) {
            $actual = $nuevo;
            if ($actual[0] < $mejorCosto[0] || ($actual[0] === $mejorCosto[0] && $actual[1] < $mejorCosto[1])) {
                $mejorCosto = $actual;
                $mejorEn = $en;
            }
            continue;
        }
        // Deshacer.
        unset($miembros[$destino][$k]);
        $miembros[$origen][$k] = true;
        $en[$k] = $origen;
        if ($otro !== null) {
            unset($miembros[$origen][$otro]);
            $miembros[$destino][$otro] = true;
            $en[$otro] = $destino;
        }
        [$costos[$origen], $costos[$destino]] = $antes;
    }

    if ($mejorCosto[0] > 0) {
        return [];
    }
    $miembros = array_fill(0, $J, []);
    foreach ($mejorEn as $k => $j) {
        $miembros[$j][$k] = true;
    }

    $salida = [];
    for ($j = 0; $j < $J; $j++) {
        $lista = array_map(fn($k) => $cruces[$k], array_keys($miembros[$j]));
        if (!empty($lista)) {
            $salida[] = calendario_jornada_desde_cruces($lista);
        }
    }

    // Las jornadas son intercambiables entre sí: se dejan las más cargadas primero, igual
    // que el reparto parejo (9-8-8-8-8), para que el cierre quede liviano.
    usort($salida, fn($x, $y) => (count($y['principal']) + count($y['adelantados'])) <=> (count($x['principal']) + count($x['adelantados'])));

    return ['plan' => $salida, 'costo' => $mejorCosto[1]];
}

/**
 * Puntúa un plan. Menor es mejor; se compara como cadena ordenable por eso los ceros.
 *
 * Orden de importancia:
 *   1. Cantidad de jornadas — cada una es un fin de semana más, y suele haber fecha tope.
 *   2. Equipos que se quedan sin jugar una jornada mientras otros juegan.
 *   3. Diferencia entre el que más veces dobla y el que menos.
 *   4. El máximo de dobletes que carga un solo equipo.
 */
function calendario_puntuar_plan(array $plan, array $equipoIds, array $doblesPrevios = []): string
{
    $dobles = array_fill_keys(array_map('intval', $equipoIds), 0);
    foreach ($doblesPrevios as $eq => $n) {
        if (isset($dobles[(int) $eq])) {
            $dobles[(int) $eq] = (int) $n;
        }
    }
    $huecos = 0;

    foreach ($plan as $jornada) {
        $juegan = [];
        foreach ($jornada['principal'] as [$a, $b]) {
            $juegan[(int) $a] = true;
            $juegan[(int) $b] = true;
        }
        foreach ($jornada['adelantados'] as [$a, $b]) {
            $juegan[(int) $a] = true;
            $juegan[(int) $b] = true;
            if (isset($dobles[(int) $a])) { $dobles[(int) $a]++; }
            if (isset($dobles[(int) $b])) { $dobles[(int) $b]++; }
        }
        foreach ($equipoIds as $eq) {
            if (!isset($juegan[(int) $eq])) {
                $huecos++;
            }
        }
    }

    $valores = array_values($dobles);
    $spread = $valores === [] ? 0 : max($valores) - min($valores);
    $tope = $valores === [] ? 0 : max($valores);

    return sprintf('%04d|%04d|%04d|%04d', count($plan), $huecos, $spread, $tope);
}

function calendario_plan_intento(array $equipoIds, int $vueltas, int|array $cupoPorJornada, ?int $semilla, ?array $rondasPrearmadas, array $yaProgramados, bool $balancearDobles, array $doblesPrevios = []): array
{
    // La fase de grupos manda sus propias rondas ya armadas (el todos contra todos de cada
    // grupo, mezclados para que una jornada tenga partidos de todos los grupos). El resto
    // del reparto — cupos por día, adelantados, fechas — funciona igual.
    $rondas = $rondasPrearmadas !== null ? array_values(array_filter($rondasPrearmadas)) : generar_fixture_round_robin($equipoIds, $vueltas);
    if (empty($rondas)) {
        return [];
    }

    // Cruces que ya están programados a mano y no hay que volver a crear. Es el caso de
    // quien ya publicó la primera jornada y solo quiere que la app arme el resto: sin
    // esto habría que borrar todo y rehacerlo, cambiando partidos ya avisados a los
    // equipos. Se comparan sin importar quién es local, porque el cruce es el mismo.
    if (!empty($yaProgramados)) {
        $fuera = [];
        foreach ($yaProgramados as [$a, $b]) {
            $par = [(int) $a, (int) $b];
            sort($par);
            $fuera[$par[0] . '-' . $par[1]] = true;
        }
        foreach ($rondas as $i => $ronda) {
            $rondas[$i] = array_values(array_filter($ronda, function ($cruce) use ($fuera) {
                $par = [(int) $cruce[0], (int) $cruce[1]];
                sort($par);
                return !isset($fuera[$par[0] . '-' . $par[1]]);
            }));
        }
        $rondas = array_values(array_filter($rondas));
        if (empty($rondas)) {
            return [];
        }
    }

    // El sorteo: se baraja el orden DENTRO de cada ronda de la que se va a robar. El
    // conjunto de equipos que termina doblando es el mismo (por eso el reparto es parejo),
    // lo que cambia es a quién le toca en qué jornada. Así es un sorteo de verdad y no
    // siempre le toca al mismo equipo la jornada 1.
    $mt = new \Random\Randomizer(
        $semilla === null ? new \Random\Engine\Secure() : new \Random\Engine\Mt19937($semilla)
    );
    foreach ($rondas as $i => $r) {
        $rondas[$i] = $mt->shuffleArray($r);
    }

    // Todos los cruces que quedan por programar, con la ronda de la que salieron. La ronda
    // sirve como preferencia (se intenta respetar el orden del round-robin), no como regla.
    $bolsa = [];
    foreach ($rondas as $i => $ronda) {
        foreach ($ronda as $cruce) {
            $bolsa[] = ['ronda' => $i, 'cruce' => $cruce];
        }
    }

    $jornadas = [];
    // Cuántas veces le ha tocado a cada equipo jugar dos veces en un mismo fin de semana.
    // Arranca con lo que ya está publicado: si no, a quien ya dobló en la jornada 1 se le
    // vuelve a cargar la mano. Pasó con la Promoción 58, que terminó doblando 3 veces.
    $dobles = [];
    foreach ($doblesPrevios as $eq => $n) {
        $dobles[(int) $eq] = (int) $n;
    }

    while (!empty($bolsa)) {
        // El cupo puede venir como lista, uno por jornada: es lo que permite estirar la
        // temporada para que termine justo en la fecha de la final, jugando por ejemplo
        // 9-9-8-8... en vez de 9 siempre y sobrar un fin de semana. Si la lista se queda
        // corta, se sigue con su último valor.
        $cupoJornada = is_array($cupoPorJornada)
            ? (int) ($cupoPorJornada[count($jornadas)] ?? end($cupoPorJornada))
            : $cupoPorJornada;

        // --- Fase 1: que juegue la MAYOR cantidad posible de equipos, sin repetir ---
        //
        // Antes esto recorría las rondas en orden y tomaba lo que cupiera. Funcionaba
        // mientras cada ronda fuera un emparejamiento perfecto (cubre a todos los equipos
        // exactamente una vez), que es como sale del round-robin. Pero en cuanto se le
        // quitan cruces — porque ya estaban programados a mano, o porque se los llevó un
        // adelantado — la ronda deja de cubrir a todos, el llenado sigue con la ronda
        // siguiente y algunos equipos se quedaban SIN JUGAR esa jornada mientras otros
        // jugaban dos veces. Pasaba de verdad: 6 de 13 jornadas quedaban así.
        //
        // Ahora se busca el emparejamiento más grande posible. No hay una fórmula simple
        // para el óptimo exacto en un grafo cualquiera, así que se prueban varios órdenes
        // al azar y se guarda el mejor; en cuanto se alcanza el máximo teórico se corta.
        // El primer intento respeta el orden de las rondas, así que cuando el fixture está
        // intacto sale el mismo resultado de siempre a la primera.
        $disponibles = [];
        foreach ($bolsa as $item) {
            $disponibles[$item['cruce'][0]] = true;
            $disponibles[$item['cruce'][1]] = true;
        }
        $tope = min($cupoJornada, intdiv(count($disponibles), 2));

        $mejor = [];
        for ($intento = 0; $intento < CALENDARIO_INTENTOS_EMPAREJAR; $intento++) {
            if ($intento === 0) {
                // Orden natural: primero las rondas más tempranas.
                $orden = $bolsa;
                usort($orden, fn($a, $b) => $a['ronda'] <=> $b['ronda']);
            } else {
                $orden = $mt->shuffleArray($bolsa);
            }

            $usados = [];
            $seleccion = [];
            foreach ($orden as $item) {
                if (count($seleccion) >= $tope) {
                    break;
                }
                [$a, $b] = $item['cruce'];
                if (isset($usados[$a]) || isset($usados[$b])) {
                    continue;
                }
                $seleccion[] = $item;
                $usados[$a] = true;
                $usados[$b] = true;
            }

            if (count($seleccion) > count($mejor)) {
                $mejor = $seleccion;
            }
            if (count($mejor) >= $tope) {
                break;
            }
        }

        $principal = $mejor;
        $vecesPorEquipo = [];
        foreach ($principal as $item) {
            $vecesPorEquipo[$item['cruce'][0]] = 1;
            $vecesPorEquipo[$item['cruce'][1]] = 1;
        }

        // Lo que no entró en la fase 1.
        $clavesUsadas = [];
        foreach ($principal as $item) {
            $clavesUsadas[$item['ronda'] . ':' . $item['cruce'][0] . '-' . $item['cruce'][1]] = true;
        }
        $resto = array_values(array_filter($bolsa, fn($x) => !isset($clavesUsadas[$x['ronda'] . ':' . $x['cruce'][0] . '-' . $x['cruce'][1]])));

        // --- Fase 2: los adelantados ---
        // Los cupos que sobran se llenan con cruces de las ÚLTIMAS rondas. Solo sirve uno
        // cuyos DOS equipos jueguen exactamente una vez hoy: si alguno ya va dos veces, un
        // tercer partido en el mismo fin de semana es abuso; si va cero es que descansa.
        //
        // Entre los que califican se prefiere a quienes MENOS veces han doblado en la
        // temporada. Antes solo mandaba la ronda, y con 16 equipos y 9 cupos hay 14
        // adelantados para repartir entre 16 equipos: a unos les tocaba 3 veces y a otros
        // 1. Doblar es inevitable, pero que siempre le toque al mismo no.
        $adelantados = [];
        while (count($principal) + count($adelantados) < $cupoJornada) {
            $elegido = null;
            $mejorPeso = null;
            foreach ($resto as $k => $item) {
                [$a, $b] = $item['cruce'];
                if (($vecesPorEquipo[$a] ?? 0) !== 1 || ($vecesPorEquipo[$b] ?? 0) !== 1) {
                    continue;
                }
                // Carga acumulada primero; a igualdad, la ronda más tardía (se roba del final).
                $carga = $balancearDobles ? (($dobles[$a] ?? 0) + ($dobles[$b] ?? 0)) : 0;
                $peso = $carga * 1000 - $item['ronda'];
                if ($mejorPeso === null || $peso < $mejorPeso) {
                    $mejorPeso = $peso;
                    $elegido = $k;
                }
            }
            if ($elegido === null) {
                break;
            }
            [$a, $b] = $resto[$elegido]['cruce'];
            $adelantados[] = $resto[$elegido];
            $vecesPorEquipo[$a] = 2;
            $vecesPorEquipo[$b] = 2;
            $dobles[$a] = ($dobles[$a] ?? 0) + 1;
            $dobles[$b] = ($dobles[$b] ?? 0) + 1;
            unset($resto[$elegido]);
        }

        $bolsa = array_values($resto);

        if (empty($principal) && empty($adelantados)) {
            break; // ya no queda nada por programar
        }
        $jornadas[] = [
            'principal' => array_map(fn($x) => $x['cruce'], $principal),
            'adelantados' => array_map(fn($x) => $x['cruce'], $adelantados),
        ];
    }

    return $jornadas;
}

/**
 * Reparte los partidos de una jornada entre los días que se juegan.
 *
 * El orden importa y no es caprichoso:
 *   1. Los adelantados van al ÚLTIMO día. Son el segundo partido de esos equipos, así que
 *      tienen que ir después, no antes.
 *   2. El partido normal de esos mismos equipos va al PRIMER día, para que les quede la
 *      noche de por medio y no jueguen dos veces el mismo día.
 *   3. El resto rellena los cupos que quedan.
 *
 * @param array $principal Cruces de la ronda de esta jornada.
 * @param array $adelantados Cruces traídos de rondas posteriores.
 * @param array<int> $cupos Partidos que caben cada día, en orden.
 * @return array<int, array<int, array{0:int,1:int,2:bool}>> Por día: [local, visitante, esAdelantado].
 */
function calendario_repartir_en_dias(array $principal, array $adelantados, array $cupos): array
{
    $dias = array_fill(0, max(1, count($cupos)), []);
    $ultimo = count($dias) - 1;

    $doblan = [];
    foreach ($adelantados as [$l, $v]) {
        $doblan[$l] = true;
        $doblan[$v] = true;
    }

    // 1 y 2: primero los que doblan, para asegurarles el cupo del primer día.
    $sobrantes = [];
    foreach ($principal as [$l, $v]) {
        if (isset($doblan[$l]) || isset($doblan[$v])) {
            $dias[0][] = [$l, $v, false];
        } else {
            $sobrantes[] = [$l, $v];
        }
    }
    foreach ($adelantados as [$l, $v]) {
        $dias[$ultimo][] = [$l, $v, true];
    }

    // 3: el resto, en el primer día donde quepa y donde ninguno de los dos ya juegue.
    foreach ($sobrantes as [$l, $v]) {
        $colocado = false;
        foreach ($dias as $i => $lista) {
            $tope = $cupos[$i] ?? 0;
            if (count($lista) >= $tope) {
                continue;
            }
            $choca = false;
            foreach ($lista as [$a, $b]) {
                if ($a === $l || $a === $v || $b === $l || $b === $v) {
                    $choca = true;
                    break;
                }
            }
            if (!$choca) {
                $dias[$i][] = [$l, $v, false];
                $colocado = true;
                break;
            }
        }
        // Si no cupo en ningún lado (cupos mal configurados), va al día con más espacio
        // libre antes que perderse: mejor un día apretado que un partido que desaparece.
        if (!$colocado) {
            $mejor = 0;
            $libre = -PHP_INT_MAX;
            foreach ($dias as $i => $lista) {
                $hueco = ($cupos[$i] ?? 0) - count($lista);
                if ($hueco > $libre) {
                    $libre = $hueco;
                    $mejor = $i;
                }
            }
            $dias[$mejor][] = [$l, $v, false];
        }
    }

    return $dias;
}

/**
 * Fechas de cada jornada, saltando las que el organizador excluyó.
 *
 * Cada jornada es un bloque semanal: si se juega sábado y domingo, la jornada 2 cae el
 * sábado y domingo siguientes. Si alguna fecha del bloque está excluida (un feriado, una
 * fecha que todavía no se confirma), el bloque COMPLETO se corre una semana y las jornadas
 * que vienen atrás se corren con él — no se parte una jornada en dos fines de semana.
 *
 * @param string $fechaInicio Primer día de juego (Y-m-d).
 * @param array<int> $diasSemana Días que se juegan, como date('w').
 * @param int $cantidadJornadas
 * @param array<string> $excluidas Fechas Y-m-d que no se juegan.
 * @return array<int, array<int, string>> Por jornada, la fecha de cada día.
 */
function calendario_fechas(string $fechaInicio, array $diasSemana, int $cantidadJornadas, array $excluidas = []): array
{
    $tsInicio = strtotime($fechaInicio);
    if ($tsInicio === false || $cantidadJornadas < 1 || empty($diasSemana)) {
        return [];
    }

    // Desplazamiento de cada día respecto al primero. Con sábado y domingo da [0, 1];
    // con miércoles y sábado da [0, 3]. Así el bloque respeta el orden real de la semana.
    $primero = (int) date('w', $tsInicio);
    $offsets = [];
    foreach ($diasSemana as $d) {
        $offsets[] = ((int) $d - $primero + 7) % 7;
    }
    sort($offsets);

    $excluidas = array_flip(array_map('strval', $excluidas));
    $fechas = [];
    $semana = 0;

    for ($j = 0; $j < $cantidadJornadas; $j++) {
        $saltos = 0;
        while (true) {
            $bloque = [];
            $choca = false;
            foreach ($offsets as $off) {
                $dias = $semana * 7 + $off;
                $ts = strtotime("+{$dias} days", $tsInicio);
                $f = date('Y-m-d', $ts !== false ? $ts : $tsInicio);
                if (isset($excluidas[$f])) {
                    $choca = true;
                    break;
                }
                $bloque[] = $f;
            }
            if (!$choca || $saltos >= CALENDARIO_MAX_SALTOS) {
                $fechas[] = $bloque;
                $semana++;
                break;
            }
            $semana++;
            $saltos++;
        }
    }

    return $fechas;
}

/**
 * Hora y cancha del partido número $indice de un día.
 *
 * Con varias canchas los partidos corren en paralelo: con 2 canchas, los partidos 1 y 2
 * son a la misma hora en canchas distintas, el 3 y el 4 una tanda después.
 *
 * @param array<string> $canchas Nombres de cancha. Vacío = una sola sede sin nombre.
 * @return array{hora: string, cancha: string}
 */
function calendario_hora_y_cancha(int $indice, string $horaInicio, int $intervaloMin, array $canchas): array
{
    $canchas = array_values(array_filter(array_map('trim', $canchas), fn($c) => $c !== ''));
    $simultaneos = max(1, count($canchas));
    $tanda = intdiv($indice, $simultaneos);

    // Se trabaja en minutos y no con strtotime encadenado: una hora mal escrita haría que
    // strtotime devuelva false y date() reviente. Aquí lo peor que pasa es que se use 09:00.
    $partes = explode(':', trim($horaInicio));
    $h = isset($partes[0]) && is_numeric($partes[0]) ? (int) $partes[0] : 9;
    $m = isset($partes[1]) && is_numeric($partes[1]) ? (int) $partes[1] : 0;
    if ($h < 0 || $h > 23 || $m < 0 || $m > 59) {
        $h = 9;
        $m = 0;
    }

    $minutos = $h * 60 + $m + $tanda * max(0, $intervaloMin);
    // Si la tanda se pasa de medianoche se queda en 23:59 en vez de dar la vuelta al día:
    // un partido a las 00:30 del día siguiente sería un error de configuración, no algo
    // que el generador deba inventar por su cuenta.
    $minutos = min($minutos, 23 * 60 + 59);

    return [
        'hora' => sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60),
        'cancha' => $canchas === [] ? '' : $canchas[$indice % count($canchas)],
    ];
}

/**
 * Reconstruye los contadores de turno y localía a partir de los partidos ya publicados.
 *
 * Al continuar un calendario, lo que ya se anunció no se puede tocar — pero sí se puede
 * compensar de aquí en adelante. Para eso hay que saber a qué tanda equivale la hora de
 * cada partido viejo, que se deduce de la hora de inicio y el intervalo del día.
 *
 * @param array<int, array{local:int, visitante:int, hora?:string, dia?:int}> $historial
 * @return array{0: array, 1: array, 2: array, 3: array}
 */
function calendario_historial_previo(array $historial, array $dias, int $simultaneos): array
{
    $vecesTurno = [];
    $acumulado = [];
    $vecesLocal = [];
    $cruceVisto = [];

    // Minuto de arranque más temprano e intervalo de referencia entre los días configurados.
    $arranque = null;
    $intervalo = 90;
    foreach ($dias as $d) {
        $partes = explode(':', trim((string) ($d['hora'] ?? '')));
        if (isset($partes[0], $partes[1]) && is_numeric($partes[0]) && is_numeric($partes[1])) {
            $min = ((int) $partes[0]) * 60 + (int) $partes[1];
            $arranque = $arranque === null ? $min : min($arranque, $min);
        }
        if ((int) ($d['intervalo'] ?? 0) > 0) {
            $intervalo = (int) $d['intervalo'];
        }
    }

    foreach ($historial as $p) {
        $local = (int) ($p['local'] ?? 0);
        $visitante = (int) ($p['visitante'] ?? 0);
        if ($local <= 0 || $visitante <= 0) {
            continue;
        }

        $tanda = 0;
        $partes = explode(':', trim((string) ($p['hora'] ?? '')));
        if ($arranque !== null && isset($partes[0], $partes[1]) && is_numeric($partes[0]) && is_numeric($partes[1])) {
            $min = ((int) $partes[0]) * 60 + (int) $partes[1];
            $tanda = max(0, intdiv($min - $arranque, max(1, $intervalo)));
        }

        foreach ([$local, $visitante] as $eq) {
            $vecesTurno[$eq][$tanda] = ($vecesTurno[$eq][$tanda] ?? 0) + 1;
            $acumulado[$eq] = ($acumulado[$eq] ?? 0) + $tanda;
        }
        $vecesLocal[$local] = ($vecesLocal[$local] ?? 0) + 1;
        $cruceVisto[min($local, $visitante) . '-' . max($local, $visitante)] = $local;
    }

    return [$vecesTurno, $acumulado, $vecesLocal, $cruceVisto];
}

/**
 * Guarda cómo juega la copa para poder reusarlo sin volver a preguntarlo.
 *
 * @param array $dias Lista de ['dia','partidos','hora','intervalo'].
 * @param array<string> $canchas
 * @param array<string> $excluidas Fechas Y-m-d que no se juegan.
 */
function calendario_config_serializar(array $dias, array $canchas, array $excluidas): string
{
    $limpios = [];
    foreach ($dias as $d) {
        $limpios[] = [
            'dia' => (int) ($d['dia'] ?? 0),
            'partidos' => max(0, (int) ($d['partidos'] ?? 0)),
            'hora' => (string) ($d['hora'] ?? '09:00'),
            'intervalo' => max(1, (int) ($d['intervalo'] ?? 90)),
        ];
    }

    return (string) json_encode([
        'dias' => $limpios,
        'canchas' => array_values(array_filter(array_map('trim', $canchas), fn($c) => $c !== '')),
        'excluidas' => array_values(array_unique(array_filter($excluidas))),
    ], JSON_UNESCAPED_UNICODE);
}

/**
 * Cómo juega la copa: días, cupos, hora, intervalo, canchas y fechas excluidas.
 *
 * Primero lo guardado. Si la copa es anterior a que esto se guardara, se deduce de los
 * encuentros que ya existen — así una liga vieja tampoco arma sus cuartos a ciegas.
 *
 * @return array{dias: array, canchas: array<string>, excluidas: array<string>}
 */
function calendario_config_del_torneo(?array $torneo, array $partidos = []): array
{
    $guardado = json_decode((string) ($torneo['calendario_config'] ?? ''), true);
    if (is_array($guardado) && !empty($guardado['dias'])) {
        return [
            'dias' => $guardado['dias'],
            'canchas' => (array) ($guardado['canchas'] ?? []),
            'excluidas' => (array) ($guardado['excluidas'] ?? []),
        ];
    }

    return calendario_config_deducida($partidos);
}

/**
 * Deduce el ritmo de la copa mirando los encuentros que ya se programaron.
 *
 * Se toma la temporada regular (las fases de eliminación son irregulares por naturaleza)
 * y de ahí salen: qué días de la semana se juega, cuántos partidos caben en cada uno, a
 * qué hora arranca y cada cuánto sale un partido.
 *
 * @return array{dias: array, canchas: array<string>, excluidas: array<string>}
 */
function calendario_config_deducida(array $partidos): array
{
    // 'grupos' es la clave con la que se guarda la temporada regular (ver FASES_LABEL).
    $regulares = array_values(array_filter(
        $partidos,
        fn($p) => ($p['fase'] ?? 'grupos') === 'grupos' && !empty($p['fecha'])
    ));
    if (empty($regulares)) {
        return ['dias' => [], 'canchas' => [], 'excluidas' => []];
    }

    // Agrupar por fecha para saber cuántos partidos entran en un día y a qué horas.
    $porFecha = [];
    $canchas = [];
    foreach ($regulares as $p) {
        $porFecha[(string) $p['fecha']][] = (string) ($p['hora'] ?? '');
        $cancha = trim((string) ($p['cancha'] ?? ''));
        if ($cancha !== '') {
            $canchas[$cancha] = true;
        }
    }

    $porDiaSemana = [];
    $minutosTodos = [];
    foreach ($porFecha as $fecha => $horas) {
        $ts = strtotime($fecha);
        if ($ts === false) {
            continue;
        }
        $dow = (int) date('w', $ts);
        $porDiaSemana[$dow]['cupo'] = max($porDiaSemana[$dow]['cupo'] ?? 0, count($horas));

        $minutos = [];
        foreach ($horas as $h) {
            $partes = explode(':', trim($h));
            if (isset($partes[0], $partes[1]) && is_numeric($partes[0]) && is_numeric($partes[1])) {
                $minutos[] = ((int) $partes[0]) * 60 + (int) $partes[1];
            }
        }
        if (empty($minutos)) {
            continue;
        }
        sort($minutos);
        $inicio = $minutos[0];
        $porDiaSemana[$dow]['inicio'] = min($porDiaSemana[$dow]['inicio'] ?? $inicio, $inicio);
        $minutosTodos[] = $minutos;
    }

    // El intervalo es la diferencia más chica entre dos horas consecutivas de un mismo día.
    $intervalo = 0;
    foreach ($minutosTodos as $minutos) {
        for ($i = 1; $i < count($minutos); $i++) {
            $dif = $minutos[$i] - $minutos[$i - 1];
            if ($dif > 0) {
                $intervalo = $intervalo === 0 ? $dif : min($intervalo, $dif);
            }
        }
    }
    $intervalo = $intervalo > 0 ? $intervalo : 90;

    ksort($porDiaSemana);
    $dias = [];
    foreach ($porDiaSemana as $dow => $datos) {
        $inicio = (int) ($datos['inicio'] ?? 540);
        $dias[] = [
            'dia' => $dow,
            'partidos' => (int) ($datos['cupo'] ?? 1),
            'hora' => sprintf('%02d:%02d', intdiv($inicio, 60), $inicio % 60),
            'intervalo' => $intervalo,
        ];
    }

    return ['dias' => $dias, 'canchas' => array_keys($canchas), 'excluidas' => []];
}

/**
 * Cuántos partidos quedan por programar (sin contar los ya publicados).
 */
function calendario_contar_partidos(array $equipoIds, int $vueltas, ?array $rondasPrearmadas, array $yaProgramados): int
{
    $rondas = $rondasPrearmadas !== null
        ? array_values(array_filter($rondasPrearmadas))
        : generar_fixture_round_robin($equipoIds, $vueltas);

    $fuera = [];
    foreach ($yaProgramados as [$a, $b]) {
        $par = [(int) $a, (int) $b];
        sort($par);
        $fuera[$par[0] . '-' . $par[1]] = true;
    }

    $total = 0;
    foreach ($rondas as $ronda) {
        foreach ($ronda as $cruce) {
            $par = [(int) $cruce[0], (int) $cruce[1]];
            sort($par);
            if (!isset($fuera[$par[0] . '-' . $par[1]])) {
                $total++;
            }
        }
    }

    return $total;
}

/**
 * Cuántos fines de semana de juego caben entre el inicio y una fecha tope, inclusive.
 *
 * Reusa el mismo cálculo de fechas del calendario, así respeta las fechas excluidas y el
 * corrimiento de semanas exactamente igual que el resultado final.
 */
function calendario_bloques_hasta(string $fechaInicio, array $diasSemana, string $fechaFin, array $excluidas): int
{
    $tsFin = strtotime($fechaFin);
    if ($tsFin === false) {
        return 0;
    }

    $bloques = calendario_fechas($fechaInicio, $diasSemana, CALENDARIO_MAX_SALTOS, $excluidas);
    $n = 0;
    foreach ($bloques as $bloque) {
        $ultima = 0;
        foreach ($bloque as $fecha) {
            $ts = strtotime((string) $fecha);
            $ultima = max($ultima, $ts === false ? 0 : $ts);
        }
        if ($ultima === 0 || $ultima > $tsFin) {
            break;
        }
        $n++;
    }

    return $n;
}

/**
 * Reparte un total de partidos en una cantidad fija de jornadas, lo más parejo posible.
 *
 * 120 partidos en 14 jornadas no da exacto (8.57): salen jornadas de 9 y de 8. Las más
 * cargadas van PRIMERO, para que el cierre de temporada —cuando la tabla se aprieta y
 * cada punto pesa— sea el tramo más liviano y no el más caótico.
 *
 * @return array<int, int> Cupo de cada jornada.
 */
function calendario_cupos_repartidos(int $totalPartidos, int $jornadas, int $cupoMax): array
{
    $jornadas = max(1, $jornadas);
    $base = intdiv($totalPartidos, $jornadas);
    $extra = $totalPartidos % $jornadas;

    $out = [];
    for ($i = 0; $i < $jornadas; $i++) {
        $out[] = max(1, min($cupoMax, $base + ($i < $extra ? 1 : 0)));
    }

    return $out;
}

/**
 * Reparte los partidos de una jornada entre los días que se juegan, lo más PAREJO posible.
 *
 * Los cupos configurados son el MÁXIMO que cabe cada día, no una proporción a respetar.
 * Antes se repartía proporcional a los cupos y lo que sobraba del redondeo se iba al
 * último día: con sábado 4 / domingo 5 y una ronda de 8 partidos (17 equipos, uno
 * descansa) salían 3 el sábado y 5 el domingo, cuando lo justo es 4 y 4. Y con 6
 * partidos salía 2 y 4.
 *
 * Ahora se llena como vasos comunicantes: un partido a la vez al día que menos lleva y
 * todavía tiene lugar. Si hay empate, al día más tardío (el que cierra la jornada), así
 * una ronda impar queda 3 / 4 y no 4 / 3. El tope de cada día se respeta siempre.
 *
 * @param array<int> $cupos Cupos configurados por día (máximo de partidos de cada uno).
 * @return array<int> Partidos de cada día; suman exactamente $cuantos (o los cupos, si no alcanza).
 */
function calendario_escalar_cupos(int $cuantos, array $cupos): array
{
    $total = array_sum($cupos);
    if ($total <= 0 || $cuantos >= $total) {
        return $cupos;
    }

    $out = array_fill_keys(array_keys($cupos), 0);
    for ($n = 0; $n < $cuantos; $n++) {
        $elegido = null;
        foreach ($cupos as $i => $tope) {
            if ($out[$i] >= $tope) {
                continue; // ese día ya está lleno
            }
            // <= : ante un empate gana el día más tardío.
            if ($elegido === null || $out[$i] <= $out[$elegido]) {
                $elegido = $i;
            }
        }
        if ($elegido === null) {
            break;
        }
        $out[$elegido]++;
    }

    return $out;
}

/**
 * Cuántos fines de semana ocupan los playoffs con esta configuración de días.
 *
 * No es "una fase = un fin de semana": con sábado y domingo, las semis caben el sábado y
 * la final (con su tercer lugar) el domingo del MISMO fin de semana. Para no duplicar esa
 * lógica se corre la previa real sobre una fecha de arranque ficticia y se cuentan las
 * semanas distintas que usó.
 */
function calendario_bloques_playoffs(array $torneo, array $diasConfig, array $excluidas = []): int
{
    $fases = torneo_fases_playoff($torneo);
    if (empty($fases) || empty($diasConfig)) {
        return 0;
    }

    // Calendario ficticio de una sola jornada; la previa arranca 7 días después de su
    // última fecha, así que las fases quedan contadas desde una base limpia sin
    // exclusiones. Se le quita la fecha_fin para que no intente anclarse: aquí solo
    // interesa CUÁNTOS fines de semana ocupa, no dónde caen.
    //
    // La jornada ficticia tiene que terminar en el ÚLTIMO día del bloque de juego (el
    // domingo, si se juega sábado y domingo). Antes terminaba siempre en sábado: la previa
    // arrancaba el domingo, partía los cuartos entre dos fines de semana y contaba 3
    // semanas donde caben 2. Con eso la temporada regular perdía un fin de semana entero
    // y el generador decía "no alcanzan los fines de semana" cuando sí alcanzaban.
    $diasSemana = array_values(array_unique(array_map(fn($d) => ((int) ($d['dia'] ?? 0)) % 7, $diasConfig)));
    $cierreBloque = $diasSemana[0];
    $mayorHueco = -1;
    foreach ($diasSemana as $d) {
        // Días hasta el siguiente día de juego: el que deja el hueco más largo cierra el bloque.
        $hueco = 7;
        foreach ($diasSemana as $otro) {
            $dif = ($otro - $d + 7) % 7;
            if ($dif > 0 && $dif < $hueco) {
                $hueco = $dif;
            }
        }
        if ($hueco > $mayorHueco) {
            $mayorHueco = $hueco;
            $cierreBloque = $d;
        }
    }
    // 2024-01-07 fue domingo (date('w') = 0): se le suman días hasta el día de cierre.
    $fechaFalsa = date('Y-m-d', strtotime('2024-01-07 +' . $cierreBloque . ' days'));
    $falso = [['numero' => 1, 'dias' => [['fecha' => $fechaFalsa, 'nombre' => '', 'partidos' => []]]]];
    $previa = calendario_previa_playoffs(array_merge($torneo, ['fecha_fin' => '']), $falso, $diasConfig, []);
    if (empty($previa)) {
        return 0;
    }

    $semanas = [];
    foreach ($previa as $fase) {
        foreach ($fase['dias'] ?? [] as $dia) {
            $ts = strtotime((string) ($dia['fecha'] ?? ''));
            if ($ts !== false) {
                $semanas[date('o-W', $ts)] = true;
            }
        }
    }

    return max(1, count($semanas));
}

/**
 * Cuántas veces dobló cada equipo en las jornadas ya publicadas.
 *
 * Doblar es jugar dos veces la misma jornada. Sin este conteo el generador arranca de
 * cero y le puede volver a tocar al que ya dobló en lo que está publicado.
 *
 * @param array<int, array{local:int, visitante:int, jornada?:int}> $historial
 * @return array<int, int>
 */
function calendario_dobles_previos(array $historial): array
{
    $porJornada = [];
    foreach ($historial as $p) {
        $j = (int) ($p['jornada'] ?? 0);
        if ($j <= 0) {
            continue;
        }
        $porJornada[$j][] = (int) ($p['local'] ?? 0);
        $porJornada[$j][] = (int) ($p['visitante'] ?? 0);
    }

    $dobles = [];
    foreach ($porJornada as $equipos) {
        foreach (array_count_values($equipos) as $eq => $veces) {
            if ($veces > 1) {
                $dobles[(int) $eq] = ($dobles[(int) $eq] ?? 0) + ($veces - 1);
            }
        }
    }

    return $dobles;
}

/**
 * Ordena los partidos de un día para que el turno no le caiga siempre al mismo.
 *
 * Sin esto el orden lo decide el fixture, que no sabe nada de horas: en el primer
 * calendario de la liga de exalumnos hubo un equipo al que le tocaron 6 veces las 3 de
 * la tarde y otro al que le tocó una sola vez. Nadie pierde un partido por eso, pero es
 * lo primero que reclama la gente, y con razón.
 *
 * El criterio: para cada tanda se toma el partido cuyos dos equipos menos veces han
 * jugado a esa hora; si empatan, pasa primero el que más tarde ha venido jugando.
 *
 * @param array<int, array{0:int, 1:int, 2:bool}> $partidos
 * @param array<int, array<int, int>> $veces  [equipo][tanda] => cuántas veces
 * @param array<int, int> $acumulado  [equipo] => suma de tandas que le han tocado
 * @return array<int, array{0:int, 1:int, 2:bool}>
 */
function calendario_ordenar_turnos(array $partidos, array $veces, array $acumulado, int $simultaneos): array
{
    $pendientes = array_values($partidos);
    $simultaneos = max(1, $simultaneos);
    $orden = [];

    for ($k = 0; $pendientes !== []; $k++) {
        $tanda = intdiv($k, $simultaneos);
        $elegido = 0;
        $mejor = null;

        foreach ($pendientes as $i => $partido) {
            $a = (int) $partido[0];
            $b = (int) $partido[1];
            $repite = ($veces[$a][$tanda] ?? 0) + ($veces[$b][$tanda] ?? 0);
            $tarde = ($acumulado[$a] ?? 0) + ($acumulado[$b] ?? 0);
            // Evitar la repetición pesa mucho más que compensar; el segundo término solo
            // desempata, por eso va en una escala aparte.
            $peso = $repite * 1000 - $tarde;
            if ($mejor === null || $peso < $mejor) {
                $mejor = $peso;
                $elegido = $i;
            }
        }

        $partido = $pendientes[$elegido];
        unset($pendientes[$elegido]);
        $pendientes = array_values($pendientes);

        $veces[(int) $partido[0]][$tanda] = ($veces[(int) $partido[0]][$tanda] ?? 0) + 1;
        $veces[(int) $partido[1]][$tanda] = ($veces[(int) $partido[1]][$tanda] ?? 0) + 1;
        $acumulado[(int) $partido[0]] = ($acumulado[(int) $partido[0]] ?? 0) + $tanda;
        $acumulado[(int) $partido[1]] = ($acumulado[(int) $partido[1]] ?? 0) + $tanda;

        $orden[] = $partido;
    }

    return [$orden, $veces, $acumulado];
}

/**
 * Decide quién va de local para que la localía quede repartida.
 *
 * Si el mismo cruce ya se jugó antes (torneos de ida y vuelta) se invierte sin pensarlo:
 * ahí la localía la manda la vuelta, no el conteo. Si es la primera vez que se ven, va de
 * local el que menos veces lo ha sido.
 *
 * @return array{0:int, 1:int}
 */
function calendario_elegir_localia(int $a, int $b, array $vecesLocal, array $cruceVisto): array
{
    $clave = min($a, $b) . '-' . max($a, $b);
    if (isset($cruceVisto[$clave])) {
        return $cruceVisto[$clave] === $a ? [$b, $a] : [$a, $b];
    }

    return ($vecesLocal[$a] ?? 0) > ($vecesLocal[$b] ?? 0) ? [$b, $a] : [$a, $b];
}

/**
 * Arma el calendario completo, listo para convertirse en encuentros.
 *
 * @param array<int> $equipoIds
 * @param array $opciones vueltas, dias (lista de ['dia','partidos','hora','intervalo']),
 *   canchas, fecha_inicio, excluidas, semilla.
 * @return array<int, array{numero:int, dias: array<int, array{fecha:string, nombre:string, partidos: array}>}>
 */
function calendario_generar(array $equipoIds, array $opciones): array
{
    $dias = array_values($opciones['dias'] ?? []);
    if (empty($dias)) {
        return [];
    }

    $cupos = array_map(fn($d) => max(0, (int) ($d['partidos'] ?? 0)), $dias);
    $cupoTotal = array_sum($cupos);
    if ($cupoTotal < 1) {
        return [];
    }

    // --- Anclar el final de la temporada a la fecha de cierre de la liga ---
    //
    // La fecha_fin configurada ES el día de la final: la temporada tiene que llenar los
    // fines de semana disponibles hasta ahí, ni terminar antes dejando semanas muertas ni
    // pasarse. Antes el generador jugaba siempre al cupo máximo y terminaba cuando se
    // acababan los partidos, donde cayera. Ahora, si hay fecha de cierre y los partidos
    // caben, el cupo se convierte en una lista por jornada (9,9,...,8,8) calculada para
    // aterrizar exacto: las jornadas cargadas van primero y el cierre queda liviano, que
    // es cuando la tabla se aprieta. Si no caben, se genera igual al máximo — el aviso de
    // que no alcanza lo da el controlador ANTES, con números.
    $cupoPlan = $cupoTotal;
    $fechaFin = (string) ($opciones['fecha_fin'] ?? '');
    if ($fechaFin !== '') {
        $totalPartidos = calendario_contar_partidos(
            $equipoIds,
            (int) ($opciones['vueltas'] ?? 1),
            isset($opciones['rondas']) ? (array) $opciones['rondas'] : null,
            (array) ($opciones['ya_programados'] ?? [])
        );
        $bloquesTotales = calendario_bloques_hasta(
            (string) ($opciones['fecha_inicio'] ?? ''),
            array_map(fn($d) => (int) ($d['dia'] ?? 0), $dias),
            $fechaFin,
            (array) ($opciones['excluidas'] ?? [])
        );
        $bloquesPlayoffs = (int) ($opciones['bloques_playoffs'] ?? 0);
        $jornadasDisponibles = $bloquesTotales - $bloquesPlayoffs;

        if ($jornadasDisponibles >= 1 && $totalPartidos > 0 && $totalPartidos <= $jornadasDisponibles * $cupoTotal) {
            $cupoPlan = calendario_cupos_repartidos($totalPartidos, $jornadasDisponibles, $cupoTotal);
        }
    }

    $plan = calendario_plan_jornadas(
        $equipoIds,
        (int) ($opciones['vueltas'] ?? 1),
        $cupoPlan,
        isset($opciones['semilla']) ? (int) $opciones['semilla'] : null,
        isset($opciones['rondas']) ? (array) $opciones['rondas'] : null,
        (array) ($opciones['ya_programados'] ?? []),
        calendario_dobles_previos((array) ($opciones['historial'] ?? []))
    );
    if (empty($plan)) {
        return [];
    }

    $fechas = calendario_fechas(
        (string) ($opciones['fecha_inicio'] ?? ''),
        array_map(fn($d) => (int) ($d['dia'] ?? 0), $dias),
        count($plan),
        (array) ($opciones['excluidas'] ?? [])
    );
    if (empty($fechas)) {
        return [];
    }

    $canchas = (array) ($opciones['canchas'] ?? []);
    $calendario = [];

    // Contadores para repartir horarios y localías. Arrancan con lo que ya está publicado
    // (al continuar un calendario), porque si no se ignoraría que a alguien ya le tocó
    // tres veces el primer turno y se le volvería a cargar la mano.
    $simultaneos = max(1, count(array_filter(array_map('trim', $canchas), fn($c) => $c !== '')));
    [$vecesTurno, $acumuladoTurno, $vecesLocal, $cruceVisto] = calendario_historial_previo(
        (array) ($opciones['historial'] ?? []),
        $dias,
        $simultaneos
    );
    $localPublicadas = $vecesLocal; // lo ya publicado no se puede invertir

    foreach ($plan as $j => $jornada) {
        // Una jornada más liviana que el máximo se reparte parejo entre los días: 8 partidos
        // con cupos 4/5 quedan 4 y 4, y 7 quedan 3 y 4 (ver calendario_escalar_cupos).
        $cuantosHoy = count($jornada['principal']) + count($jornada['adelantados']);
        $repartidos = calendario_repartir_en_dias(
            $jornada['principal'],
            $jornada['adelantados'],
            calendario_escalar_cupos($cuantosHoy, $cupos)
        );
        $diasJornada = [];

        foreach ($repartidos as $i => $partidos) {
            if (empty($partidos)) {
                continue;
            }

            [$partidos, $vecesTurno, $acumuladoTurno] = calendario_ordenar_turnos(
                array_values($partidos),
                $vecesTurno,
                $acumuladoTurno,
                $simultaneos
            );

            $partidosDia = [];
            foreach ($partidos as $k => [$unoA, $unoB, $adelantado]) {
                [$local, $visitante] = calendario_elegir_localia((int) $unoA, (int) $unoB, $vecesLocal, $cruceVisto);
                $vecesLocal[$local] = ($vecesLocal[$local] ?? 0) + 1;
                $cruceVisto[min($local, $visitante) . '-' . max($local, $visitante)] = $local;

                $horario = calendario_hora_y_cancha(
                    $k,
                    (string) ($dias[$i]['hora'] ?? '09:00'),
                    (int) ($dias[$i]['intervalo'] ?? 90),
                    $canchas
                );
                $partidosDia[] = [
                    'local' => $local,
                    'visitante' => $visitante,
                    'adelantado' => $adelantado,
                    'hora' => $horario['hora'],
                    'cancha' => $horario['cancha'],
                ];
            }
            $diasJornada[] = [
                'fecha' => $fechas[$j][$i] ?? ($fechas[$j][0] ?? ''),
                'nombre' => CALENDARIO_DIAS[(int) ($dias[$i]['dia'] ?? 0)] ?? '',
                'partidos' => $partidosDia,
            ];
        }

        // Al continuar un calendario ya empezado, la numeración sigue desde la última
        // jornada existente en vez de volver a 1.
        $calendario[] = ['numero' => $j + 1 + (int) ($opciones['jornada_inicial'] ?? 0), 'dias' => $diasJornada];
    }

    // Última pasada: emparejar las localías. Se hace al final y no sobre la marcha porque
    // decidirlo partido a partido depende del orden y salía disparejo según el sorteo.
    return calendario_balancear_localias($calendario, $localPublicadas);
}

/** Vueltas máximas de la pasada que empareja las localías. Corta sola mucho antes. */
const CALENDARIO_VUELTAS_LOCALIA = 200;

/**
 * Empareja las localías dando vuelta partidos hasta que nadie tenga 2 de más.
 *
 * Elegir local sobre la marcha ("va el que menos veces lo ha sido") es miope: depende del
 * orden en que salen los partidos y según el sorteo terminaba en 6-9 o en 7-8 de puro
 * azar. Esta pasada lo arregla después, con el calendario ya armado: busca un partido
 * donde el local ya tiene al menos 2 de más que su rival y lo invierte. Cada vuelta
 * reduce la diferencia, así que termina sola.
 *
 * Los cruces que aparecen dos veces (ida y vuelta) no se tocan: ahí la localía ya está
 * pareja por definición e invertir uno solo rompería la vuelta.
 *
 * @param array<int, int> $vecesLocalPrevias Localías de lo ya publicado, que no se puede tocar.
 */
function calendario_balancear_localias(array $calendario, array $vecesLocalPrevias = []): array
{
    // Índice de todos los partidos que sí se pueden invertir.
    $refs = [];
    $conteoPar = [];
    foreach ($calendario as $j => $jornada) {
        foreach ($jornada['dias'] as $d => $dia) {
            foreach ($dia['partidos'] as $p => $partido) {
                $a = (int) $partido['local'];
                $b = (int) $partido['visitante'];
                $clave = min($a, $b) . '-' . max($a, $b);
                $conteoPar[$clave] = ($conteoPar[$clave] ?? 0) + 1;
                $refs[] = ['j' => $j, 'd' => $d, 'p' => $p, 'clave' => $clave];
            }
        }
    }
    if (empty($refs)) {
        return $calendario;
    }

    $local = $vecesLocalPrevias;
    foreach ($calendario as $jornada) {
        foreach ($jornada['dias'] as $dia) {
            foreach ($dia['partidos'] as $partido) {
                $local[(int) $partido['local']] = ($local[(int) $partido['local']] ?? 0) + 1;
            }
        }
    }

    // Cuántos partidos juega cada equipo: define cuántos DEBERÍA jugar en casa.
    $jugados = [];
    foreach ($calendario as $jornada) {
        foreach ($jornada['dias'] as $dia) {
            foreach ($dia['partidos'] as $partido) {
                $jugados[(int) $partido['local']] = ($jugados[(int) $partido['local']] ?? 0) + 1;
                $jugados[(int) $partido['visitante']] = ($jugados[(int) $partido['visitante']] ?? 0) + 1;
            }
        }
    }

    // Solo los invertibles: un cruce de ida y vuelta ya está parejo por definición.
    $invertibles = array_values(array_filter($refs, fn($r) => ($conteoPar[$r['clave']] ?? 0) === 1));

    for ($vuelta = 0; $vuelta < CALENDARIO_VUELTAS_LOCALIA; $vuelta++) {
        // ¿Alguien tiene de más? Se atiende primero al que más se pasa.
        $sobra = null;
        $peor = 0;
        foreach ($jugados as $eq => $n) {
            $exceso = ($local[$eq] ?? 0) - (int) ceil($n / 2);
            if ($exceso > $peor) {
                $peor = $exceso;
                $sobra = (int) $eq;
            }
        }
        if ($sobra === null) {
            break;
        }

        // Cadena de partidos desde el que sobra hasta alguno que le falte, siguiendo
        // siempre "de local a visitante". Invertir toda la cadena le quita uno al primero
        // y le da uno al último; los del medio quedan igual. Con un cruce directo no
        // siempre alcanza: si el que sobra visita al que le falta, hay que dar la vuelta
        // por un tercero, y eso es justo lo que encuentra esta búsqueda.
        $previo = [$sobra => null];
        $cola = [$sobra];
        $destino = null;

        while ($cola !== [] && $destino === null) {
            $actual = array_shift($cola);
            foreach ($invertibles as $i => $r) {
                $partido = $calendario[$r['j']]['dias'][$r['d']]['partidos'][$r['p']];
                if ((int) $partido['local'] !== $actual) {
                    continue;
                }
                $siguiente = (int) $partido['visitante'];
                if (array_key_exists($siguiente, $previo)) {
                    continue;
                }
                $previo[$siguiente] = ['de' => $actual, 'ref' => $i];
                // Sirve de destino cualquiera que todavía pueda recibir un partido de
                // local sin pasarse de su cuota. Con 15 partidos la cuota es 7 u 8, así
                // que quien va en 7 sí puede recibir uno más: exigir que fuera menos de 7
                // dejaba sin arreglo el caso de un equipo con muchos de local y el resto
                // justo en la raya.
                if (($local[$siguiente] ?? 0) < (int) ceil(($jugados[$siguiente] ?? 0) / 2)) {
                    $destino = $siguiente;
                    break;
                }
                $cola[] = $siguiente;
            }
        }

        if ($destino === null) {
            break; // no hay forma de mejorarlo más
        }

        for ($nodo = $destino; $previo[$nodo] !== null; $nodo = $previo[$nodo]['de']) {
            $r = $invertibles[$previo[$nodo]['ref']];
            $partido = &$calendario[$r['j']]['dias'][$r['d']]['partidos'][$r['p']];
            [$partido['local'], $partido['visitante']] = [$partido['visitante'], $partido['local']];
            unset($partido);
        }
        $local[$sobra]--;
        $local[$destino] = ($local[$destino] ?? 0) + 1;
    }

    return $calendario;
}

/**
 * Le pone fecha, día, hora y cancha a los cruces de una fase de eliminación.
 *
 * Antes estos partidos nacían todos el mismo día, sin hora y sin cancha, y había que
 * acomodarlos a mano uno por uno. Eso rompía todo lo que se cuidó en la temporada
 * regular: cuatro cuartos de final el sábado con el domingo vacío, y el primer turno
 * cayéndole otra vez al mismo. Ahora se usa el mismo criterio:
 *
 *   - Los partidos se agrupan de dos en dos (esos dos ganadores se cruzan después, así
 *     que tienen que descansar lo mismo) y las parejas se reparten entre los días.
 *   - Dentro del día, el turno se le da a quien menos veces le ha tocado ese horario.
 *   - Se respetan las fechas que no se juegan.
 *
 * @param array<int, array{local: array, visitante: array, etiqueta: string}> $cruces
 * @param array $config Lo que devuelve calendario_config_del_torneo().
 * @return array<int, array{cruce: array, fecha: string, hora: string, cancha: string}>
 */
function calendario_ubicar_cruces(array $cruces, array $partidosExistentes, array $config, string $desdeFecha): array
{
    $cruces = array_values($cruces);
    if (empty($cruces)) {
        return [];
    }

    $dias = array_values($config['dias'] ?? []);
    $canchas = array_values(array_filter(array_map('trim', (array) ($config['canchas'] ?? [])), fn($c) => $c !== ''));

    // Sin días configurados no hay nada que repartir: todos el mismo día, como antes.
    if (empty($dias)) {
        return array_map(fn($c) => ['cruce' => $c, 'fecha' => $desdeFecha, 'hora' => '', 'cancha' => ''], $cruces);
    }

    $bloques = calendario_fechas(
        $desdeFecha,
        array_map(fn($d) => (int) ($d['dia'] ?? 0), $dias),
        max(1, (int) ceil(count($cruces) / max(1, count($dias)))) + 1,
        (array) ($config['excluidas'] ?? [])
    );
    if (empty($bloques)) {
        return array_map(fn($c) => ['cruce' => $c, 'fecha' => $desdeFecha, 'hora' => '', 'cancha' => ''], $cruces);
    }

    // Días disponibles, uno detrás de otro, con el cupo de cada uno.
    $slots = [];
    foreach ($bloques as $bloque) {
        foreach ($bloque as $i => $fecha) {
            $slots[] = [
                'fecha' => $fecha,
                'cupo' => max(1, (int) ($dias[$i]['partidos'] ?? 1)),
                'hora' => (string) ($dias[$i]['hora'] ?? '09:00'),
                'intervalo' => max(1, (int) ($dias[$i]['intervalo'] ?? 90)),
                'cruces' => [],
            ];
        }
    }

    // Repartir por parejas, rotando los días antes de repetir uno.
    $parejas = array_chunk($cruces, 2);
    $indice = 0;
    foreach ($parejas as $k => $pareja) {
        $destino = $k % count($slots);
        $vueltas = 0;
        while ($vueltas < count($slots) && count($slots[$destino]['cruces']) + count($pareja) > $slots[$destino]['cupo']) {
            $destino = ($destino + 1) % count($slots);
            $vueltas++;
        }
        foreach ($pareja as $c) {
            $slots[$destino]['cruces'][] = $c;
        }
        $indice = max($indice, $destino);
    }

    $simultaneos = max(1, count($canchas));
    [$vecesTurno, $acumuladoTurno] = calendario_historial_previo(
        array_map(fn($p) => [
            'local' => (int) ($p['equipo_local'] ?? 0),
            'visitante' => (int) ($p['equipo_visitante'] ?? 0),
            'hora' => (string) ($p['hora'] ?? ''),
        ], $partidosExistentes),
        $dias,
        $simultaneos
    );

    $salida = [];
    foreach ($slots as $slot) {
        if (empty($slot['cruces'])) {
            continue;
        }

        // Se reusa el mismo ordenador de turnos de la temporada regular. Necesita pares
        // de ids, así que se traducen los cruces y luego se vuelven a casar por posición.
        $pares = array_map(fn($c) => [(int) $c['local']['id'], (int) $c['visitante']['id'], false], $slot['cruces']);
        [$ordenados, $vecesTurno, $acumuladoTurno] = calendario_ordenar_turnos($pares, $vecesTurno, $acumuladoTurno, $simultaneos);

        foreach ($ordenados as $k => [$a, $b]) {
            $cruce = null;
            foreach ($slot['cruces'] as $c) {
                if ((int) $c['local']['id'] === (int) $a && (int) $c['visitante']['id'] === (int) $b) {
                    $cruce = $c;
                    break;
                }
            }
            if ($cruce === null) {
                continue;
            }
            $horario = calendario_hora_y_cancha($k, $slot['hora'], $slot['intervalo'], $canchas);
            $salida[] = [
                'cruce' => $cruce,
                'fecha' => $slot['fecha'],
                'hora' => $horario['hora'],
                'cancha' => $horario['cancha'],
            ];
        }
    }

    return $salida;
}

/**
 * Fechas que quedarían reservadas para los playoffs, después de la última jornada.
 *
 * Solo se reservan FECHAS, no se crean encuentros: todavía no se sabe quién clasifica, y
 * un partido de semifinal necesita sus dos equipos. El organizador ve las fechas en la
 * vista previa para planificar la cancha, y programa los cruces cuando termine la liga.
 *
 * El reparto sigue el orden natural de una final: las rondas con varios partidos abren el
 * fin de semana y la final lo cierra, para que el campeón se decida de último.
 *
 * @return array<int, array{fase:string, label:string, fecha:string, dia:string, partidos:int}>
 */
function calendario_previa_playoffs(array $torneo, array $calendario, array $diasConfig, array $excluidas = []): array
{
    $fases = torneo_fases_playoff($torneo);
    if (empty($fases) || empty($calendario) || empty($diasConfig)) {
        return [];
    }

    // Se ordenan según el catálogo y no según cómo el organizador marcó las casillas.
    $ordenadas = array_values(array_filter(FASES_PLAYOFF_CATALOGO, fn($f) => in_array($f, $fases, true)));
    if (empty($ordenadas)) {
        return [];
    }

    // Los playoffs arrancan el fin de semana siguiente al último de la temporada regular.
    $ultima = end($calendario);
    $ultimaFecha = '';
    foreach ($ultima['dias'] as $dia) {
        $ultimaFecha = $dia['fecha'] !== '' ? $dia['fecha'] : $ultimaFecha;
    }
    if ($ultimaFecha === '') {
        return [];
    }

    // Un día después de la última jornada, no siete. Sumar una semana entera desde el
    // DOMINGO de cierre caía en el domingo siguiente, y el cálculo de bloques ya no veía
    // el sábado de ese fin de semana (quedaba "en el pasado"): el sábado se corría una
    // semana más y la final se salía de la fecha de cierre. Con +1 día el bloque que
    // sigue es el fin de semana entrante completo — que de todos modos es una semana
    // después de la jornada, porque la jornada ocupa su bloque completo.
    $tsSiguiente = strtotime('+1 day', (int) strtotime($ultimaFecha));
    if ($tsSiguiente === false) {
        return [];
    }

    // Cuántos partidos lleva cada fase: la final y el tercer lugar son uno solo; las demás
    // se van duplicando hacia atrás (1 final -> 2 semis -> 4 cuartos...).
    $partidosPorFase = [];
    $cuenta = 1;
    foreach (array_reverse($ordenadas) as $f) {
        if ($f === 'tercer_lugar' || $f === 'final') {
            $partidosPorFase[$f] = 1;
            continue;
        }
        $partidosPorFase[$f] = $cuenta = max(2, $cuenta * 2);
    }

    // El armado real vive en esta función interna para poder correrlo más de una vez con
    // distintas fechas de arranque: es lo que permite ANCLAR la final a la fecha de cierre
    // de la liga (ver más abajo) sin duplicar toda la lógica de parejas y cupos.
    $armar = function (int $tsArranque) use ($ordenadas, $partidosPorFase, $diasConfig, $excluidas): array {

    // Todos los días de playoffs disponibles, uno detrás de otro. Se piden fines de semana
    // de sobra (uno por fase más dos) y se reutiliza el mismo cálculo de fechas de la
    // temporada regular, para que también respete las fechas excluidas.
    $bloques = calendario_fechas(
        date('Y-m-d', $tsArranque),
        array_map(fn($d) => (int) $d['dia'], $diasConfig),
        count($ordenadas) + 2,
        $excluidas
    );

    $slots = [];
    foreach ($bloques as $iBloque => $bloque) {
        foreach ($bloque as $i => $fecha) {
            $slots[] = [
                'fecha' => $fecha,
                'dia' => CALENDARIO_DIAS[(int) $diasConfig[$i]['dia']] ?? '',
                'cupo' => max(0, (int) ($diasConfig[$i]['partidos'] ?? 0)),
                'usado' => 0,
                'semana' => $iBloque,
            ];
        }
    }
    if (empty($slots)) {
        return [];
    }

    $salida = [];
    $desde = 0; // primer día libre: una fase nunca empieza antes de que termine la anterior

    foreach ($ordenadas as $f) {
        $partidos = $partidosPorFase[$f] ?? 1;

        // El tercer lugar y la final se juegan el MISMO día: el tercer lugar abre la
        // jornada y la final la cierra. Por eso el tercer lugar no adelanta el puntero.
        $comparteConLaFinal = $f === 'tercer_lugar' && in_array('final', $ordenadas, true);

        // Los partidos se agrupan de dos en dos porque esos dos ganadores se enfrentan
        // en la ronda siguiente: si se jugaran en días distintos, uno llegaría con un día
        // menos de descanso. Por eso una pareja nunca se parte, pero DOS parejas sí pueden
        // ir en días distintos — que es lo que reparte los cuartos entre sábado y domingo
        // en vez de amontonarlos todos el sábado.
        $parejas = [];
        $restan = $partidos;
        while ($restan > 0) {
            $parejas[] = min(2, $restan);
            $restan -= 2;
        }

        $porSlot = [];
        $ultimoUsado = $desde;

        foreach ($parejas as $k => $tamano) {
            // Se rota entre los días disponibles antes de repetir uno: así con cuartos de
            // final salen 2 el sábado y 2 el domingo, y no 4 el sábado con el domingo libre.
            $intentos = 0;
            $indice = $desde + ($k % max(1, count($diasConfig)));
            while ($intentos < count($slots)) {
                $slot = $slots[$indice] ?? null;
                if ($slot !== null && $slot['usado'] + $tamano <= $slot['cupo']) {
                    break;
                }
                $indice++;
                $intentos++;
            }
            if (!isset($slots[$indice])) {
                break; // no hay más días configurados; el resto se programa a mano
            }

            $slots[$indice]['usado'] += $tamano;
            $porSlot[$indice] = ($porSlot[$indice] ?? 0) + $tamano;
            $ultimoUsado = max($ultimoUsado, $indice);
        }

        if (empty($porSlot)) {
            continue;
        }
        ksort($porSlot);

        $dias = [];
        foreach ($porSlot as $indice => $cuantos) {
            $dias[] = [
                'fecha' => $slots[$indice]['fecha'],
                'nombre' => $slots[$indice]['dia'],
                'partidos' => $cuantos,
            ];
        }

        $salida[] = [
            'fase' => $f,
            'label' => FASES_LABEL[$f] ?? $f,
            'dias' => $dias,
            'total' => array_sum(array_column($dias, 'partidos')),
            'desde' => $dias[0]['fecha'],
            'hasta' => $dias[count($dias) - 1]['fecha'],
        ];

        // La fase siguiente arranca el día DESPUÉS del último que usó esta, salvo el
        // tercer lugar, que le deja el mismo día a la final.
        $desde = $comparteConLaFinal ? $ultimoUsado : $ultimoUsado + 1;
    }

    return $salida;
    }; // fin de $armar

    $salida = $armar($tsSiguiente);

    // --- Anclar la final a la fecha de cierre de la liga ---
    //
    // La fecha_fin de la copa ES el día de la final. Si los playoffs pegados a la última
    // jornada terminan antes, se corren fines de semana hacia adelante hasta que la final
    // caiga en el bloque de esa fecha. Se prueba bajando de a una semana porque las
    // fechas excluidas pueden hacer que un corrimiento "exacto" se pase.
    $fechaFin = trim((string) ($torneo['fecha_fin'] ?? ''));
    $tsFin = $fechaFin !== '' ? strtotime($fechaFin) : false;

    $ultimaDe = function (array $fases): int {
        $max = 0;
        foreach ($fases as $fase) {
            foreach ($fase['dias'] ?? [] as $dia) {
                $ts = strtotime((string) ($dia['fecha'] ?? ''));
                $max = max($max, $ts === false ? 0 : $ts);
            }
        }
        return $max;
    };

    if ($tsFin !== false && !empty($salida)) {
        $ultimo = $ultimaDe($salida);
        if ($ultimo > 0 && $ultimo < $tsFin) {
            $saltos = (int) intdiv($tsFin - $ultimo, 7 * 86400);
            for (; $saltos > 0; $saltos--) {
                $candidato = $armar((int) strtotime("+{$saltos} week", $tsSiguiente));
                $ultimoCand = $ultimaDe($candidato);
                if (!empty($candidato) && $ultimoCand > 0 && $ultimoCand <= $tsFin) {
                    $salida = $candidato;
                    break;
                }
            }
        }
    }

    return $salida;
}

/**
 * Resumen para la vista previa: cuántos partidos por día lleva cada jornada y qué equipos
 * juegan dos veces. Es lo que el organizador aprueba ANTES de que se cree nada.
 *
 * @return array{jornadas: array, total: int, adelantados: int, dobles_por_equipo: array}
 */
function calendario_resumen(array $calendario, array $equiposPorId = []): array
{
    $filas = [];
    $total = 0;
    $adelantados = 0;
    $doblesPorEquipo = [];

    foreach ($calendario as $jornada) {
        $porDia = [];
        $dobles = [];
        $primeraFecha = '';
        $ultimaFecha = '';

        foreach ($jornada['dias'] as $dia) {
            $porDia[] = ['nombre' => $dia['nombre'], 'fecha' => $dia['fecha'], 'cantidad' => count($dia['partidos'])];
            $total += count($dia['partidos']);
            if ($primeraFecha === '') {
                $primeraFecha = $dia['fecha'];
            }
            $ultimaFecha = $dia['fecha'];

            foreach ($dia['partidos'] as $p) {
                if (!empty($p['adelantado'])) {
                    $adelantados++;
                    foreach ([$p['local'], $p['visitante']] as $id) {
                        $dobles[$id] = true;
                        $doblesPorEquipo[$id] = ($doblesPorEquipo[$id] ?? 0) + 1;
                    }
                }
            }
        }

        $nombresDobles = [];
        foreach (array_keys($dobles) as $id) {
            $nombresDobles[] = $equiposPorId[$id]['nombre'] ?? ('Equipo ' . $id);
        }

        $filas[] = [
            'numero' => $jornada['numero'],
            'dias' => $porDia,
            'desde' => $primeraFecha,
            'hasta' => $ultimaFecha,
            'total' => array_sum(array_column($porDia, 'cantidad')),
            'dobles' => $nombresDobles,
        ];
    }

    return [
        'jornadas' => $filas,
        'total' => $total,
        'adelantados' => $adelantados,
        'dobles_por_equipo' => $doblesPorEquipo,
    ];
}

// ---------------------------------------------------------------------------
// Ordenar los horarios de una jornada a mano (arrastrar las tarjetas).
// ---------------------------------------------------------------------------

/**
 * Los días de una jornada con lo necesario para reordenarlos: a qué hora arranca cada
 * día, cada cuánto sale un partido y si el día se puede tocar.
 *
 * Un día con algún partido ya JUGADO queda bloqueado entero: mover los demás correría
 * horas alrededor de un resultado en firme y la ficha de ese partido dejaría de cuadrar.
 *
 * La hora de arranque es la del primer partido que ese día tiene HOY (respeta lo que el
 * organizador haya ajustado a mano); el intervalo sale de la configuración del calendario
 * para ese día de la semana y, si no hay, de la menor diferencia entre los partidos del día.
 *
 * @param array $lista Encuentros de la jornada.
 * @param array $config Lo que devuelve calendario_config_del_torneo().
 * @return array<int, array{fecha:string, inicio:string, intervalo:int, canchas:array, bloqueado:bool, partidos:array}>
 */
function calendario_dias_de_jornada(array $lista, array $config): array
{
    $porFecha = [];
    foreach ($lista as $p) {
        $fecha = (string) ($p['fecha'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            continue;
        }
        $porFecha[$fecha][] = $p;
    }
    ksort($porFecha);

    $canchas = array_values(array_filter(array_map('trim', (array) ($config['canchas'] ?? [])), fn($c) => $c !== ''));
    $intervaloPorDia = [];
    foreach ((array) ($config['dias'] ?? []) as $d) {
        $intervaloPorDia[((int) ($d['dia'] ?? 0)) % 7] = max(0, (int) ($d['intervalo'] ?? 0));
    }

    $dias = [];
    foreach ($porFecha as $fecha => $partidos) {
        usort($partidos, fn($a, $b) => strcmp((string) $a['hora'], (string) $b['hora']));
        $minutos = [];
        foreach ($partidos as $p) {
            if (preg_match('/^(\d{1,2}):(\d{2})/', (string) ($p['hora'] ?? ''), $m) === 1) {
                $minutos[] = (int) $m[1] * 60 + (int) $m[2];
            }
        }
        sort($minutos);
        $inicio = $minutos[0] ?? 9 * 60;

        $intervalo = $intervaloPorDia[(int) date('w', (int) strtotime($fecha))] ?? 0;
        if ($intervalo <= 0) {
            for ($i = 1; $i < count($minutos); $i++) {
                $dif = $minutos[$i] - $minutos[$i - 1];
                if ($dif > 0 && ($intervalo <= 0 || $dif < $intervalo)) {
                    $intervalo = $dif;
                }
            }
        }

        $dias[] = [
            'fecha' => $fecha,
            'inicio' => sprintf('%02d:%02d', intdiv($inicio, 60), $inicio % 60),
            'intervalo' => $intervalo > 0 ? $intervalo : 60,
            'canchas' => $canchas,
            'bloqueado' => (bool) array_filter($partidos, fn($p) => ($p['estado'] ?? '') === 'jugado'),
            'partidos' => $partidos,
        ];
    }

    return $dias;
}

/**
 * Aplica el nuevo orden que mandó el organizador y recalcula las horas.
 *
 * No se confía en nada de lo que llega del navegador salvo el ORDEN: las horas se
 * calculan aquí. Se rechaza todo si:
 *   - viene una fecha que no es de la jornada, o un día bloqueado (tiene jugados);
 *   - falta algún encuentro movible, sobra alguno, o viene repetido (ids de otra jornada
 *     u otra copa no pasan porque solo se aceptan los de esta lista);
 *   - un equipo queda jugando dos veces el mismo día.
 *
 * @param array $lista Encuentros de la jornada.
 * @param mixed $orden Lo que llegó en $_POST['orden']: [fecha => [id, id, ...]].
 * @return array{cambios: array<int, array{fecha:string, hora:string, cancha:string}>, error: string}
 */
function calendario_reordenar_jornada(array $lista, mixed $orden, array $config): array
{
    $falla = fn(string $msg) => ['cambios' => [], 'error' => $msg];
    if (!is_array($orden) || $orden === []) {
        return $falla('No llegó el nuevo orden. Vuelve a intentarlo.');
    }

    $dias = calendario_dias_de_jornada($lista, $config);
    $diaPorFecha = [];
    $movibles = [];
    $partidoPorId = [];
    foreach ($dias as $d) {
        $diaPorFecha[$d['fecha']] = $d;
        foreach ($d['partidos'] as $p) {
            $partidoPorId[(int) $p['id']] = $p;
            if (!$d['bloqueado']) {
                $movibles[(int) $p['id']] = true;
            }
        }
    }

    $vistos = [];
    $nuevo = [];
    foreach ($orden as $fecha => $ids) {
        $fecha = (string) $fecha;
        if (!isset($diaPorFecha[$fecha]) || $diaPorFecha[$fecha]['bloqueado'] || !is_array($ids)) {
            return $falla('Ese día no se puede reordenar (no es de esta jornada o ya tiene partidos jugados).');
        }
        $nuevo[$fecha] = [];
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id)) {
                return $falla('El orden recibido no es válido.');
            }
            $id = (int) $id;
            if (!isset($movibles[$id]) || isset($vistos[$id])) {
                return $falla('El orden recibido no coincide con los encuentros de la jornada. Recarga la página e inténtalo de nuevo.');
            }
            $vistos[$id] = true;
            $nuevo[$fecha][] = $id;
        }
    }
    if (count($vistos) !== count($movibles)) {
        return $falla('Faltan encuentros en el orden recibido. Recarga la página e inténtalo de nuevo.');
    }

    $cambios = [];
    foreach ($nuevo as $fecha => $ids) {
        $equiposHoy = [];
        foreach ($ids as $i => $id) {
            $p = $partidoPorId[$id];
            foreach ([(int) $p['equipo_local'], (int) $p['equipo_visitante']] as $eq) {
                if (isset($equiposHoy[$eq])) {
                    return $falla('Un equipo quedaría jugando dos veces el ' . (CALENDARIO_DIAS[(int) date('w', (int) strtotime($fecha))] ?? '') . ' ' . date('d/m', (int) strtotime($fecha)) . '. Corrige el orden antes de guardar.');
                }
                $equiposHoy[$eq] = true;
            }
            $dia = $diaPorFecha[$fecha];
            $turno = calendario_hora_y_cancha($i, $dia['inicio'], $dia['intervalo'], $dia['canchas']);
            $cancha = $turno['cancha'] !== '' ? $turno['cancha'] : (string) ($p['cancha'] ?? '');
            if ($fecha !== (string) $p['fecha'] || $turno['hora'] !== substr((string) $p['hora'], 0, 5) || $cancha !== (string) ($p['cancha'] ?? '')) {
                $cambios[$id] = ['fecha' => $fecha, 'hora' => $turno['hora'], 'cancha' => $cancha];
            }
        }
    }

    return ['cambios' => $cambios, 'error' => ''];
}

/** Máximo de canchas que se pueden configurar en una copa. */
const CANCHAS_MAXIMO = 20;

/**
 * Canchas que mandó el formulario del generador: una casilla por cancha (canchas[]),
 * tantas como diga "Cantidad de canchas" (num_canchas).
 *
 * - Una sola cancha sin nombre = sede única sin nombre (como siempre: la cancha no se
 *   muestra en el calendario).
 * - Con dos o más, la que se deje en blanco se llama "Cancha N": si no tuvieran nombre
 *   no se podría saber en cuál juega cada partido.
 * - Se sigue aceptando el formato viejo (texto separado por comas) por si llega de una
 *   pestaña abierta antes del cambio.
 *
 * @return array<int, string>
 */
function calendario_canchas_desde_formulario(array $post): array
{
    $nombres = $post['canchas'] ?? [];
    if (is_string($nombres)) {
        $nombres = explode(',', $nombres);
    }
    $nombres = array_map(fn($n) => mb_substr(trim((string) $n), 0, 60), (array) $nombres);

    $cantidad = isset($post['num_canchas']) ? (int) $post['num_canchas'] : count($nombres);
    $cantidad = max(1, min(CANCHAS_MAXIMO, $cantidad));
    $nombres = array_slice(array_pad($nombres, $cantidad, ''), 0, $cantidad);

    if ($cantidad === 1) {
        return $nombres[0] === '' ? [] : [$nombres[0]];
    }
    $resultado = [];
    foreach ($nombres as $i => $nombre) {
        $nombre = $nombre !== '' ? $nombre : 'Cancha ' . ($i + 1);
        // Dos canchas con el mismo nombre serían la misma: se numera la repetida.
        $base = $nombre;
        $n = 2;
        while (in_array($nombre, $resultado, true)) {
            $nombre = $base . ' ' . $n++;
        }
        $resultado[] = $nombre;
    }
    return $resultado;
}

// ---------------------------------------------------------------------------
// Vista "Calendario" de Encuentros (panel del organizador)
// ---------------------------------------------------------------------------

const CALENDARIO_MESES = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
    'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
const CALENDARIO_DIAS_CORTOS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

/**
 * Normaliza el mes pedido en la URL (?mes=2026-11). Si viene vacío o mal escrito se usa
 * el mes de $hoy. Acota a ±10 años para que nadie arme URLs absurdas.
 */
function calendario_mes_valido(?string $mes, string $hoy): string
{
    $mes = trim((string) $mes);
    if (preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
        $anioHoy = (int) substr($hoy, 0, 4);
        if (abs((int) $m[1] - $anioHoy) <= 10) {
            return $mes;
        }
    }
    return substr($hoy, 0, 7);
}

/**
 * Arma la cuadrícula de un mes para la vista Calendario: semanas de lunes a domingo,
 * con los días del mes anterior/siguiente que completan la primera y la última semana
 * (marcados delMes=false). Cada día trae sus encuentros ordenados por hora y las
 * jornadas que se juegan ese día. Función pura: no toca la base ni la sesión.
 *
 * @param string $mes      'YYYY-MM' ya validado (ver calendario_mes_valido)
 * @param array  $partidos encuentros de la copa (fecha 'YYYY-MM-DD', hora, jornada…)
 * @param string $hoy      'YYYY-MM-DD'
 */
function calendario_mes_cuadricula(string $mes, array $partidos, string $hoy): array
{
    $primero = new DateTimeImmutable($mes . '-01');
    $ultimo = $primero->modify('last day of this month');

    // Encuentros por día (solo los que tienen fecha válida).
    $porDia = [];
    foreach ($partidos as $p) {
        $fecha = (string) ($p['fecha'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $porDia[$fecha][] = $p;
        }
    }
    foreach ($porDia as &$lista) {
        usort($lista, fn($a, $b) => strcmp((string) ($a['hora'] ?? '99:99'), (string) ($b['hora'] ?? '99:99'))
            ?: ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0)));
    }
    unset($lista);

    // Del lunes de la semana del día 1 al domingo de la semana del último día.
    $inicio = $primero->modify('-' . ((int) $primero->format('N') - 1) . ' days');
    $fin = $ultimo->modify('+' . (7 - (int) $ultimo->format('N')) . ' days');

    $semanas = [];
    $semana = [];
    $totalMes = 0;
    for ($d = $inicio; $d <= $fin; $d = $d->modify('+1 day')) {
        $fecha = $d->format('Y-m-d');
        $lista = $porDia[$fecha] ?? [];
        $delMes = $d->format('Y-m') === $mes;
        if ($delMes) {
            $totalMes += count($lista);
        }
        // La etiqueta "J13" es solo de la temporada regular: en semis, final o ubicación
        // el número de jornada no le dice nada a nadie.
        $regulares = array_filter($lista, fn($p) => ($p['fase'] ?? 'grupos') === 'grupos');
        $jornadas = array_values(array_unique(array_map(fn($p) => (int) ($p['jornada'] ?? 0), $regulares)));
        $jornadas = array_values(array_filter($jornadas, fn($j) => $j > 0));
        sort($jornadas);
        $semana[] = [
            'fecha' => $fecha,
            'dia' => (int) $d->format('j'),
            'delMes' => $delMes,
            'esHoy' => $fecha === $hoy,
            'finDeSemana' => (int) $d->format('N') >= 6,
            'partidos' => $lista,
            'jornadas' => $jornadas,
        ];
        if (count($semana) === 7) {
            $semanas[] = $semana;
            $semana = [];
        }
    }

    return [
        'mes' => $mes,
        'titulo' => CALENDARIO_MESES[(int) $primero->format('n')] . ' ' . $primero->format('Y'),
        'anterior' => $primero->modify('-1 month')->format('Y-m'),
        'siguiente' => $primero->modify('+1 month')->format('Y-m'),
        'esMesActual' => $mes === substr($hoy, 0, 7),
        'semanas' => $semanas,
        'totalMes' => $totalMes,
        'sinFecha' => count(array_filter($partidos, fn($p) => !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['fecha'] ?? '')))),
    ];
}

/**
 * Siglas cortas de un equipo para las casillas del calendario, donde no cabe el nombre:
 *   "Promoción 47" → "P47"  (si lleva número, letra inicial + el número)
 *   "Deportivo Norte" → "DN" (varias palabras: sus iniciales, hasta 3)
 *   "Comunicaciones" → "COM" (una palabra: sus 3 primeras letras)
 */
function calendario_siglas_equipo(string $nombre): string
{
    $nombre = trim(preg_replace('/\s+/u', ' ', $nombre));
    if ($nombre === '') {
        return '?';
    }
    $palabras = explode(' ', $nombre);
    $numero = '';
    $letras = [];
    foreach ($palabras as $p) {
        if (preg_match('/^\d+$/', $p)) {
            $numero = $p;
        } elseif (!in_array(mb_strtolower($p), ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'fc', 'cf'], true)) {
            $letras[] = $p;
        }
    }
    if ($letras === []) {
        $letras = [$palabras[0]];
    }
    if ($numero !== '') {
        return mb_strtoupper(mb_substr($letras[0], 0, 1)) . $numero;
    }
    if (count($letras) === 1) {
        return mb_strtoupper(mb_substr($letras[0], 0, 3));
    }
    return mb_strtoupper(implode('', array_map(fn($p) => mb_substr($p, 0, 1), array_slice($letras, 0, 3))));
}

const CALENDARIO_DIAS_LARGOS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

/**
 * Choques de horario entre encuentros por jugar: un equipo con dos partidos el mismo día
 * a la misma hora, o una cancha con dos partidos a la misma hora. Pasa al mover partidos
 * a mano, al armar una ronda o al agregar encuentros sueltos (como la cuadrangular), y
 * nadie lo nota hasta que llegan los dos equipos a la cancha.
 *
 * @return array<int, string> Un texto por choque, listo para mostrar.
 */
function partidos_choques_horario(array $partidos, array $equiposPorId): array
{
    $porMomento = [];
    foreach ($partidos as $p) {
        if (($p['estado'] ?? '') === 'jugado' || trim((string) ($p['fecha'] ?? '')) === '' || trim((string) ($p['hora'] ?? '')) === '') {
            continue;
        }
        $porMomento[$p['fecha'] . ' ' . substr((string) $p['hora'], 0, 5)][] = $p;
    }
    ksort($porMomento);

    $choques = [];
    foreach ($porMomento as $momento => $lista) {
        if (count($lista) < 2) {
            continue;
        }
        [$fecha, $hora] = explode(' ', $momento);
        $cuando = formatear_fecha_corta($fecha) . ' a las ' . $hora;

        $vecesEquipo = [];
        $vecesCancha = [];
        foreach ($lista as $p) {
            foreach (['equipo_local', 'equipo_visitante'] as $lado) {
                $vecesEquipo[(int) $p[$lado]] = ($vecesEquipo[(int) $p[$lado]] ?? 0) + 1;
            }
            $cancha = mb_strtolower(trim((string) ($p['cancha'] ?? '')));
            if ($cancha !== '') {
                $vecesCancha[$cancha][] = trim((string) $p['cancha']);
            }
        }
        foreach ($vecesEquipo as $id => $veces) {
            if ($veces > 1) {
                $choques[] = ($equiposPorId[$id]['nombre'] ?? 'Un equipo') . " tiene {$veces} encuentros el {$cuando}.";
            }
        }
        foreach ($vecesCancha as $nombres) {
            if (count($nombres) > 1) {
                $choques[] = $nombres[0] . ' tiene ' . count($nombres) . " encuentros el {$cuando}.";
            }
        }
    }

    return $choques;
}
