<?php // ---------- Podio de cierre ----------
      // Va ARRIBA del hero y de todo lo demás: cuando una temporada termina, lo primero
      // que quiere ver quien entra es quién salió campeón, no el próximo partido. ?>
<?php if (!empty($podio)): ?>
<section class="seccion-podio text-center py-5" style="background:linear-gradient(135deg, <?= e($torneo['color_primario']) ?>, <?= e($torneo['color_secundario']) ?>);">
    <div class="container">
        <p class="kicker mb-2" style="color:rgba(255,255,255,.85);"><i class="bi bi-trophy-fill me-1"></i>Temporada <?= e($torneo['temporada']) ?> finalizada</p>
        <h2 class="text-white mb-1">¡Felicidades <?= e($podio['campeon']['nombre']) ?>!</h2>
        <p class="mb-4" style="color:rgba(255,255,255,.8);"><?= e(podio_titulo(1, $torneo['genero'] ?? null)) ?> de <?= e($torneo['nombre']) ?></p>

        <div class="row g-3 justify-content-center">
            <?php foreach (['campeon' => 1, 'subcampeon' => 2, 'tercero' => 3] as $clavePodio => $puestoPodio): ?>
            <?php if (empty($podio[$clavePodio])) { continue; } ?>
            <div class="col-6 col-md-4" style="<?= $puestoPodio === 1 ? 'order:-1;' : '' ?>">
                <div class="podio-tarjeta h-100 p-4 rounded-4" style="background:rgba(255,255,255,.14);backdrop-filter:blur(4px);">
                    <div class="fs-1 mb-2"><?= $puestoPodio === 1 ? '🥇' : ($puestoPodio === 2 ? '🥈' : '🥉') ?></div>
                    <div class="mb-2"><?= logo_equipo($podio[$clavePodio], $puestoPodio === 1 ? 84 : 64) ?></div>
                    <div class="small text-uppercase fw-bold" style="color:rgba(255,255,255,.75);letter-spacing:.08em;"><?= e(podio_titulo($puestoPodio, $torneo['genero'] ?? null)) ?></div>
                    <div class="text-white <?= $puestoPodio === 1 ? 'fs-4' : 'fs-6' ?> fw-semibold"><?= e($podio[$clavePodio]['nombre']) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <a href="<?= e(url_copa('podio_imagen.php')) ?>" class="btn btn-outline-luz rounded-pill px-4 mt-4"><i class="bi bi-share me-1"></i>Compartir el podio</a>
    </div>
</section>
<?php endif; ?>

<!-- HERO -->
<header class="hero-copa">
    <div class="container">
        <div class="row align-items-center gy-5">
            <div class="col-lg-7">
                <p class="kicker mb-3"><i class="bi bi-stars me-1"></i>Temporada <?= e($torneo['temporada']) ?></p>
                <h1 class="text-white mb-3"><?= e($torneo['nombre']) ?> <span class="text-degradado d-block d-sm-inline"><?= e($torneo['subtitulo']) ?></span></h1>
                <?php // La frase a veces ya viene con su punto (y hasta con comillas): antes se le
                      // pegaba otro y salía «historia.".» — solo se agrega si le falta. ?>
                <?php $fraseHero = trim((string) $torneo['hero_frase']); ?>
                <?php $fraseHero .= ($fraseHero !== '' && !preg_match('/[.!?…]["»”\']?$/u', $fraseHero)) ? '.' : ''; ?>
                <p class="fs-5 mb-4 lead-hero" style="color:rgba(255,255,255,.8);max-width:560px;"><?= e($fraseHero) ?> <?= e($torneo['descripcion']) ?></p>
                <div class="d-flex flex-wrap gap-3 mb-5">
                    <?php if (!empty($portadaFaseFinal)): ?>
                    <a href="#fase-final" class="btn btn-degradado btn-lg rounded-pill px-4"><i class="bi bi-trophy-fill me-1"></i>Ver <?= e(mb_strtolower($portadaFaseFinal['titulo'])) ?></a>
                    <?php else: ?>
                    <a href="<?= url_copa('tabla.php') ?>" class="btn btn-degradado btn-lg rounded-pill px-4">Ver tabla de posiciones</a>
                    <?php endif; ?>
                    <a href="<?= url_copa('calendario.php') ?>" class="btn btn-outline-luz btn-lg rounded-pill px-4">Calendario completo</a>
                </div>
                <?php // Cada cuadro lleva a donde dice su etiqueta. Nace de ver a la gente
                      // tocándolos esperando que abrieran algo: un número grande al lado de
                      // la palabra "Equipos" parece un botón, aunque no lo fuera.
                      //
                      // "Jugados" abre el calendario en la ÚLTIMA jornada con resultados,
                      // que es lo que alguien busca cuando toca ese número: qué pasó el fin
                      // de semana, no el listado completo desde agosto. ?>
                <?php
                $jornadaConResultados = 0;
                foreach ($partidos as $pStat) {
                    // Solo temporada regular: las fases finales llevan un número de jornada
                    // interno que no existe en el calendario por jornadas.
                    if (($pStat['estado'] ?? '') === 'jugado' && ($pStat['fase'] ?? 'grupos') === 'grupos') {
                        $jornadaConResultados = max($jornadaConResultados, (int) ($pStat['jornada'] ?? 0));
                    }
                }
                $urlJugados = $jornadaConResultados > 0
                    ? url_copa('calendario.php?jornada=' . $jornadaConResultados)
                    : url_copa('calendario.php');
                ?>
                <div class="row row-cols-2 row-cols-sm-4 g-3">
                    <div class="col"><a href="<?= url_copa('equipos.php') ?>" class="hero-stat"><span class="stat-icono"><i class="bi bi-people-fill"></i></span><div class="valor"><?= count($equipos) ?></div><div class="etiqueta">Equipos</div></a></div>
                    <div class="col"><a href="<?= url_copa('calendario.php') ?>" class="hero-stat"><span class="stat-icono"><?= icono_balon_img($deporte, 20) ?></span><div class="valor"><?= count($partidos) ?></div><div class="etiqueta">Partidos</div></a></div>
                    <div class="col"><a href="<?= e($urlJugados) ?>" class="hero-stat"><span class="stat-icono"><i class="bi bi-check2-circle"></i></span><div class="valor"><?= $totalJugados ?></div><div class="etiqueta">Jugados</div></a></div>
                    <div class="col"><a href="<?= url_copa('calendario.php') ?>" class="hero-stat"><span class="stat-icono"><i class="bi bi-calendar2-week"></i></span><div class="valor"><?= $jornadaActual ?></div><div class="etiqueta">Jornadas</div></a></div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="balones-3d">
                    <?php
                    // Si la copa subió su logo, ÉL preside el hero sobre su disco blanco,
                    // con el balón del deporte asomando detrás para que el fondo no se
                    // sienta vacío. Sin logo, el balón solo, como siempre.
                    $balonHero = url('assets/img/' . (DEPORTES[$torneo['deporte'] ?? '']['balon'] ?? 'balon-basketball.png'));
                    ?>
                    <?php if (!empty($torneo['logo'])): ?>
                    <img src="<?= e($balonHero) ?>" alt="" class="balon-real balon-flotante-2 balon-detras-logo">
                    <img src="<?= e(url_imagen((string) $torneo['logo'])) ?>" alt="<?= e($torneo['nombre']) ?>" class="logo-hero-solo balon-flotante-1 balon-hero-solo">
                    <?php else: ?>
                    <img src="<?= e($balonHero) ?>" alt="<?= e($torneo['nombre']) ?>" class="balon-real balon-flotante-1 balon-hero-solo">
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</header>

<?php // ---------- FASE FINAL ----------
      // Cuando ya se juegan cuartos, semis o la final, eso es lo que la gente viene a ver:
      // va primero, en grande la ronda actual y debajo cómo se llegó ahí. La tabla de la
      // temporada regular queda después. ?>
<?php if (!empty($portadaFaseFinal)): ?>
<section class="seccion portada-fase-final" id="fase-final">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 seccion-titulo">
            <div>
                <p class="eyebrow mb-1"><i class="bi bi-trophy-fill me-1"></i>Fase final</p>
                <h2 class="mb-0"><?= e($portadaFaseFinal['titulo']) ?></h2>
            </div>
            <a href="<?= e(url_copa('calendario.php?fase=' . urlencode($portadaFaseFinal['fase']))) ?>" class="btn btn-outline-secondary rounded-pill btn-sm">Ver en el calendario <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="row g-3 justify-content-center">
            <?php foreach ($portadaFaseFinal['destacados'] as $p):
                $local = $equiposPorId[$p['equipo_local']] ?? null; $visit = $equiposPorId[$p['equipo_visitante']] ?? null;
                if ($local === null || $visit === null) { continue; }
                $jugado = ($p['estado'] ?? '') === 'jugado'; $lado = $jugado ? partido_ganador_lado($p) : null;
                $esFinal = ($p['fase'] ?? '') === 'final'; ?>
            <div class="<?= $esFinal && count($portadaFaseFinal['destacados']) > 1 ? 'col-12 col-lg-8' : 'col-md-6 col-lg-5' ?>">
                <div class="partido-card fila-clicable h-100 <?= $esFinal ? 'partido-card--final' : '' ?>" data-href="<?= e(url_copa('partido.php?id=' . (int) $p['id'])) ?>">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <span class="badge-jornada"><?= $esFinal ? '<i class="bi bi-trophy-fill me-1"></i>' : '' ?><?= e(partido_nombre_fase($p)) ?></span>
                        <?php if ($jugado): ?>
                        <span class="badge badge-estado-jugado rounded-pill px-3 py-2"><i class="bi bi-check-circle me-1"></i>Finalizado</span>
                        <?php else: ?>
                        <span class="small text-muted"><i class="bi bi-calendar3 me-1"></i><?= formatear_fecha_larga($p['fecha']) ?><?= trim((string) $p['hora']) !== '' ? ' · ' . e($p['hora']) : '' ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div class="equipo-col"><?= logo_equipo($local, $esFinal ? 72 : 56) ?><span class="nombre <?= $lado === 'local' ? 'text-success' : '' ?>"><?= e($local['nombre']) ?></span></div>
                        <?php if ($jugado): ?>
                        <div class="marcador"><?= (int) $p['marcador_local'] ?> - <?= (int) $p['marcador_visitante'] ?><?php if (partido_texto_penales($p) !== ''): ?><div class="small fw-semibold"><?= e(partido_texto_penales($p)) ?></div><?php endif; ?></div>
                        <?php else: ?>
                        <div class="fw-bold text-muted fs-5">VS</div>
                        <?php endif; ?>
                        <div class="equipo-col"><?= logo_equipo($visit, $esFinal ? 72 : 56) ?><span class="nombre <?= $lado === 'visitante' ? 'text-success' : '' ?>"><?= e($visit['nombre']) ?></span></div>
                    </div>
                    <?php if (trim((string) $p['cancha']) !== ''): ?>
                    <p class="text-center small text-muted mt-2 mb-0"><i class="bi bi-geo-alt me-1"></i><?= e($p['cancha']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($portadaFaseFinal['anteriores'])): ?>
        <div class="row g-3 mt-2 justify-content-center">
            <?php foreach ($portadaFaseFinal['anteriores'] as $faseAnt => $lista): ?>
            <div class="col-md-6 col-lg-4">
                <div class="fase-anterior">
                    <div class="small fw-bold text-uppercase text-muted mb-2"><?= e(FASES_LABEL[$faseAnt] ?? $faseAnt) ?></div>
                    <?php foreach ($lista as $p):
                        $local = $equiposPorId[$p['equipo_local']] ?? null; $visit = $equiposPorId[$p['equipo_visitante']] ?? null;
                        if ($local === null || $visit === null) { continue; }
                        $jugado = ($p['estado'] ?? '') === 'jugado'; $lado = $jugado ? partido_ganador_lado($p) : null; ?>
                    <a class="fase-anterior-fila" href="<?= e(url_copa('partido.php?id=' . (int) $p['id'])) ?>">
                        <span class="text-truncate <?= $lado === 'local' ? 'fw-bold' : '' ?>"><?= e($local['nombre']) ?></span>
                        <span class="fase-anterior-marcador"><?= $jugado ? e(partido_resultado_texto($p)) : 'vs' ?></span>
                        <span class="text-truncate text-end <?= $lado === 'visitante' ? 'fw-bold' : '' ?>"><?= e($visit['nombre']) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<!-- TABLA PREVIEW -->
<section class="seccion" id="tabla">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 seccion-titulo">
            <div>
                <p class="eyebrow mb-1">Clasificación</p>
                <h2 class="mb-0"><?= !empty($portadaFaseFinal) ? 'Tabla de la temporada regular' : 'Tabla de posiciones' ?></h2>
            </div>
            <a href="<?= url_copa('tabla.php') ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3 mt-3 mt-sm-0">Ver tabla completa <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
        <div class="table-responsive tabla-clasica-marco">
            <table class="table tabla-posiciones tabla-clasica align-middle mb-0">
                <thead>
                    <tr>
                        <th class="col-fija col-pos">#</th>
                        <th class="col-fija col-equipo">Club</th>
                        <th class="text-center">PJ</th>
                        <th class="text-center">G</th>
                        <th class="text-center">P</th>
                        <th class="text-center col-pts">Pts</th>
                        <th class="text-center">DIF</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($top5 as $fila): ?>
                    <tr class="fila-clicable <?= (!$esLiga && $fila['posicion'] <= $zonaPlayoff) ? 'zona-playoff' : '' ?>" data-href="<?= e(url_copa('equipo.php?id=' . $fila['equipo']['id'])) ?>">
                        <td class="col-fija col-pos">
                            <span class="pos-num <?= $fila['posicion'] === 1 ? 'oro' : ($fila['posicion'] === 2 ? 'plata' : ($fila['posicion'] === 3 ? 'bronce' : '')) ?>"><?= $fila['posicion'] ?></span>
                        </td>
                        <td class="col-fija col-equipo">
                            <a href="<?= url_copa('equipo.php?id=' . $fila['equipo']['id']) ?>" class="d-flex flex-nowrap align-items-center gap-2 text-decoration-none text-dark">
                                <?= logo_equipo($fila['equipo'], 28) ?>
                                <span class="nombre-club"><?= e($fila['equipo']['nombre']) ?></span>
                            </a>
                        </td>
                        <td class="text-center"><?= $fila['pj'] ?></td>
                        <td class="text-center"><?= $fila['pg'] ?></td>
                        <td class="text-center"><?= $fila['pp'] ?></td>
                        <td class="text-center col-pts"><?= $fila['pts'] ?></td>
                        <td class="text-center fw-semibold <?= $fila['dif'] > 0 ? 'text-success' : ($fila['dif'] < 0 ? 'text-danger' : 'text-muted') ?>"><?= $fila['dif'] > 0 ? '+' : '' ?><?= $fila['dif'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$esLiga): ?>
        <?php if ($zonaPlayoff > 0): ?>
        <p class="small text-muted mt-3 mb-0"><span class="d-inline-block" style="width:10px;height:10px;background:var(--color-acento);border-radius:2px;"></span> Zona de Playoffs (Top <?= (int) $zonaPlayoff ?>)</p>
        <?php endif; ?>
        <?php else: ?>
        <p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>Liga a puntos: el campeón es quien termine la temporada en el primer lugar.</p>
        <?php endif; ?>
    </div>
</section>

<!-- GOLEADORES (solo si hay eventos cargados) -->
<?php if (!empty($topGoleadores)): ?>
<section class="seccion pt-0" id="goleadores">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 seccion-titulo">
            <div>
                <p class="eyebrow mb-1"><?= e(forma_genero($torneo['genero'] ?? null, 'Máximos anotadores', 'Máximas anotadoras')) ?></p>
                <h2 class="mb-0">Tabla de <?= e($basketball || es_voleibol($deporte) ? 'anotación' : forma_genero($torneo['genero'] ?? null, 'goleadores', 'goleadoras')) ?></h2>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table tabla-posiciones align-middle mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th><?= e(forma_genero($torneo['genero'] ?? null, 'Jugador', 'Jugadora')) ?></th>
                        <th>Equipo</th>
                        <th class="text-center"><?= e(etiqueta_anotaciones($deporte)) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php // La fila entera abre el perfil del jugador; el nombre del equipo
                          // tiene su propio enlace, que gana al clic de la fila. ?>
                    <?php foreach ($topGoleadores as $i => $g): ?>
                    <tr class="fila-clicable" data-href="<?= e(url_copa('jugador.php?id=' . (int) $g['jugador']['id'])) ?>">
                        <td data-label="#">
                            <span class="pos-num <?= $i === 0 ? 'oro' : ($i === 1 ? 'plata' : ($i === 2 ? 'bronce' : '')) ?>"><?= $i + 1 ?></span>
                        </td>
                        <td class="td-equipo" data-label="<?= e(forma_genero($torneo['genero'] ?? null, 'Jugador', 'Jugadora')) ?>">
                            <span class="fw-semibold">#<?= e($g['jugador']['dorsal']) ?> <?= e($g['jugador']['nombre']) ?></span>
                        </td>
                        <td data-label="Equipo">
                            <?php if (!empty($g['equipo'])): ?>
                            <a href="<?= url_copa('equipo.php?id=' . (int) $g['equipo']['id']) ?>" class="small text-muted text-decoration-none"><?= e($g['equipo']['nombre']) ?></a>
                            <?php endif; ?>
                        </td>
                        <td class="text-center fw-bold" data-label="<?= e(etiqueta_anotaciones($deporte)) ?>"><?= $g['goles'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>

<?php // El premio defensivo, espejo de la tabla de goleadores. Se calcula por equipo
      // (goles en contra del marcador, que siempre existen) y se muestra el nombre del
      // portero registrado en la plantilla: así se entrega este premio en las ligas
      // amateur — a la portería, y la portería tiene nombre. ?>
<?php if (!empty($topPorterias)): ?>
<section class="seccion pt-0" id="porterias">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 seccion-titulo">
            <div>
                <p class="eyebrow mb-1"><?= e($basketball ? 'Los que menos reciben' : 'Los menos vencidos') ?></p>
                <h2 class="mb-0"><?= e($basketball ? 'Mejor defensa' : 'Portería menos vencida') ?></h2>
                <?php if ((int) ($torneo['porteria_alcance'] ?? 0) > 0): ?>
                <p class="small text-muted mb-0 mt-1">Compiten los <?= (int) $torneo['porteria_alcance'] ?> mejor clasificados de la tabla.</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table tabla-posiciones align-middle mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Equipo</th>
                        <th><?= e($basketball ? 'Defensa' : forma_genero($torneo['genero'] ?? null, 'Portero', 'Portera')) ?></th>
                        <th class="text-center">PJ</th>
                        <th class="text-center"><?= e($basketball ? 'PC' : 'GC') ?></th>
                        <th class="text-center">Prom.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php // Fila -> página del equipo; cada portero con enlace a su perfil. ?>
                    <?php foreach ($topPorterias as $i => $pv): ?>
                    <tr class="fila-clicable" data-href="<?= e(url_copa('equipo.php?id=' . (int) $pv['equipo']['id'])) ?>">
                        <td data-label="#">
                            <span class="pos-num <?= $i === 0 ? 'oro' : ($i === 1 ? 'plata' : ($i === 2 ? 'bronce' : '')) ?>"><?= $i + 1 ?></span>
                        </td>
                        <td class="td-equipo" data-label="Equipo">
                            <div class="d-flex align-items-center gap-2">
                                <?= logo_equipo($pv['equipo'], 28) ?>
                                <span class="fw-semibold"><?= e($pv['equipo']['nombre']) ?></span>
                            </div>
                        </td>
                        <td data-label="<?= e($basketball ? 'Defensa' : 'Portero') ?>">
                            <?php if (!empty($pv['porteros'])): ?>
                                <span class="small"><?php foreach ($pv['porteros'] as $k => $po): ?><?= $k > 0 ? ' / ' : '' ?><a href="<?= url_copa('jugador.php?id=' . (int) $po['id']) ?>" class="text-decoration-none">#<?= e($po['dorsal']) ?> <?= e($po['nombre']) ?></a><?php endforeach; ?></span>
                            <?php else: ?>
                                <span class="small text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center" data-label="PJ"><?= $pv['jugados'] ?></td>
                        <td class="text-center" data-label="<?= e($basketball ? 'PC' : 'GC') ?>"><?= $pv['goles_contra'] ?></td>
                        <td class="text-center fw-bold" data-label="Prom."><?= number_format($pv['promedio'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="small text-muted mt-2 mb-0">
            <?= e($basketball ? 'PC = puntos en contra' : 'GC = goles en contra') ?> · Prom. = por partido jugado. Ordenado por promedio, para no castigar a quien ha jugado más.
        </p>
    </div>
</section>
<?php endif; ?>

<!-- PARTIDOS -->
<section class="seccion bg-white bg-opacity-50" style="background:#eef2f7;">
    <div class="container">
        <div class="row gy-5">
            <div class="col-lg-6">
                <div class="seccion-titulo mb-4">
                    <p class="eyebrow mb-1">Agenda</p>
                    <h2 class="mb-0">Próximos partidos</h2>
                </div>
                <div class="d-flex flex-column gap-3">
                    <?php // La tarjeta entera abre la ficha del encuentro, igual que en la
                          // página del equipo. Aquí no lo hacía y la gente las tocaba
                          // esperando que abrieran algo — una tarjeta con marcador parece
                          // un botón aunque no lo sea. ?>
                    <?php foreach ($proximos as $p): $local = $equiposPorId[$p['equipo_local']]; $visit = $equiposPorId[$p['equipo_visitante']]; ?>
                    <div class="partido-card fila-clicable" data-href="<?= e(url_copa('partido.php?id=' . (int) $p['id'])) ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <?php // La jornada lleva al calendario de esa jornada; el resto de la tarjeta abre el partido. ?>
                            <?php if (partido_nombre_fase($p) !== ''): ?><span class="badge-jornada"><?= e(partido_nombre_fase($p)) ?></span><?php else: ?><a href="<?= e(url_copa('calendario.php?jornada=' . (int) $p['jornada'])) ?>" class="badge-jornada badge-jornada--enlace" title="Ver todos los partidos de la jornada <?= (int) $p['jornada'] ?>">Jornada <?= (int) $p['jornada'] ?> <i class="bi bi-chevron-right"></i></a><?php endif; ?>
                            <span class="small text-muted"><i class="bi bi-calendar3 me-1"></i><?= formatear_fecha_larga($p['fecha']) ?> · <?= e($p['hora']) ?></span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between">
                            <div class="equipo-col"><?= logo_equipo($local, 52) ?><span class="nombre"><?= e($local['nombre']) ?></span></div>
                            <div class="fw-bold text-muted">VS</div>
                            <div class="equipo-col"><?= logo_equipo($visit, 52) ?><span class="nombre"><?= e($visit['nombre']) ?></span></div>
                        </div>
                        <p class="text-center small text-muted mt-2 mb-0"><i class="bi bi-geo-alt me-1"></i><?= e($p['cancha']) ?></p>
                    </div>
                    <?php endforeach; ?>
                    <?php if (empty($proximos)): ?>
                        <p class="text-muted">No hay partidos programados por el momento.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="seccion-titulo mb-4">
                    <p class="eyebrow mb-1">Resultados</p>
                    <h2 class="mb-0">Últimos marcadores</h2>
                </div>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($resultados as $p): $local = $equiposPorId[$p['equipo_local']]; $visit = $equiposPorId[$p['equipo_visitante']]; $ganoLocal = partido_ganador_lado($p) === 'local'; ?>
                    <div class="partido-card fila-clicable" data-href="<?= e(url_copa('partido.php?id=' . (int) $p['id'])) ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <?php // La jornada lleva al calendario de esa jornada; el resto de la tarjeta abre el partido. ?>
                            <?php if (partido_nombre_fase($p) !== ''): ?><span class="badge-jornada"><?= e(partido_nombre_fase($p)) ?></span><?php else: ?><a href="<?= e(url_copa('calendario.php?jornada=' . (int) $p['jornada'])) ?>" class="badge-jornada badge-jornada--enlace" title="Ver todos los partidos de la jornada <?= (int) $p['jornada'] ?>">Jornada <?= (int) $p['jornada'] ?> <i class="bi bi-chevron-right"></i></a><?php endif; ?>
                            <span class="badge badge-estado-jugado rounded-pill px-3 py-2"><i class="bi bi-check-circle me-1"></i>Finalizado</span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between">
                            <div class="equipo-col">
                                <?= logo_equipo($local, 52) ?>
                                <span class="nombre <?= $ganoLocal ? 'text-success' : '' ?>"><?= e($local['nombre']) ?></span>
                            </div>
                            <div class="marcador"><?= $p['marcador_local'] ?> - <?= $p['marcador_visitante'] ?><?php if (partido_texto_penales($p) !== ''): ?><div class="small fw-semibold"><?= e(partido_texto_penales($p)) ?></div><?php endif; ?></div>
                            <div class="equipo-col">
                                <?= logo_equipo($visit, 52) ?>
                                <span class="nombre <?= !$ganoLocal ? 'text-success' : '' ?>"><?= e($visit['nombre']) ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- EQUIPOS -->
<section class="seccion" id="equipos">
    <div class="container">
        <div class="seccion-titulo mb-4">
            <p class="eyebrow mb-1">La liga</p>
            <h2 class="mb-0">Equipos de la temporada</h2>
        </div>
        <div class="row row-cols-2 row-cols-md-4 g-3">
            <?php foreach ($equipos as $eq): ?>
            <div class="col">
                <a href="<?= url_copa('equipo.php?id=' . $eq['id']) ?>" class="equipo-tile">
                    <?= logo_equipo($eq, 68) ?>
                    <div class="nombre"><?= e($eq['nombre']) ?></div>
                    <div class="ciudad"><?= e($eq['ciudad']) ?></div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- PATROCINADORES -->
<?php vista('parciales/seccion_patrocinadores', compact('torneo', 'patrocOficiales', 'patrocOro', 'patrocPlata')); ?>
