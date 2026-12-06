<header class="hero-copa" style="padding-bottom:3rem;">
    <div class="container">
        <div class="equipo-hero" style="background:linear-gradient(135deg, <?= e($equipo['color_primario']) ?>, <?= e($equipo['color_secundario']) ?>);">
            <div class="row align-items-center gy-4">
                <?php // Escudo del encabezado: esfera grande con el logo COMPLETO adentro
                      // (contain, no cover: el recorte circular se comía las puntas del
                      // escudo) y el balón del deporte asomando detrás, para que el fondo
                      // no se sienta vacío. ?>
                <div class="col-auto">
                    <div class="escudo-hero">
                        <img src="<?= url('assets/img/' . (DEPORTES[$torneo['deporte'] ?? '']['balon'] ?? 'balon-basketball.png')) ?>" class="escudo-hero-balon" alt="">
                        <div class="escudo-hero-plato">
                            <?php if (!empty($equipo['logo'])): ?>
                                <img src="<?= e(url_imagen((string) $equipo['logo'])) ?>" alt="<?= e($equipo['nombre']) ?>">
                            <?php else: ?>
                                <?= escudo_svg($equipo['nombre'], $equipo['color_primario'] ?? '#e8410c', $equipo['color_secundario'] ?? '#ffb300', 120, (string) ($equipo['siglas'] ?? '')) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col">
                    <p class="small text-uppercase fw-bold mb-1" style="letter-spacing:.1em;opacity:.85;"><?= e($equipo['ciudad']) ?></p>
                    <h1 class="mb-2"><?= e($equipo['nombre']) ?></h1>
                    <p class="mb-2" style="max-width:560px;opacity:.9;"><?= e($equipo['descripcion']) ?></p>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="<?= url_copa('equipo_reporte.php?id=' . (int) $equipo['id']) ?>" class="btn btn-outline-luz btn-sm rounded-pill px-3"><i class="bi bi-file-earmark-text me-1"></i>Reporte del equipo (PDF)</a>
                        <?php // La nómina que el capitán imprime, marca a mano y entrega al árbitro. ?>
                        <a href="<?= url_copa('nomina.php?id=' . (int) $equipo['id']) ?>" class="btn btn-outline-luz btn-sm rounded-pill px-3"><i class="bi bi-clipboard-check me-1"></i>Nómina para el árbitro</a>
                    </div>
                </div>
                <?php if ($filaEquipo): ?>
                <div class="col-auto text-center">
                    <div class="hero-stat"><div class="valor">#<?= $filaEquipo['posicion'] ?></div><div class="etiqueta">Posición actual</div></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>

<section class="seccion pt-4">
    <div class="container">
        <div class="row g-4 mb-5">
            <div class="col-6 col-md-3">
                <div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-person-badge-fill"></i></span><div class="fs-3 fw-bold"><?= e($equipo['entrenador']) ?></div><div class="small text-muted"><?= e(forma_genero($torneo['genero'] ?? null, 'Entrenador', 'Entrenadora')) ?></div></div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-geo-alt-fill"></i></span><div class="fs-3 fw-bold"><?= e($equipo['sede']) ?></div><div class="small text-muted">Sede local</div></div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-calendar-heart-fill"></i></span><div class="fs-3 fw-bold"><?= e($equipo['fundacion']) ?></div><div class="small text-muted">Fundación</div></div>
            </div>
            <div class="col-6 col-md-3">
                <?php if ($torneo['permite_empates']): ?>
                <div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-trophy-fill"></i></span><div class="fs-3 fw-bold"><?= $filaEquipo['pg'] ?? 0 ?>-<?= $filaEquipo['pe'] ?? 0 ?>-<?= $filaEquipo['pp'] ?? 0 ?></div><div class="small text-muted">Récord (G-E-P)</div></div>
                <?php else: ?>
                <div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-trophy-fill"></i></span><div class="fs-3 fw-bold"><?= $filaEquipo['pg'] ?? 0 ?>-<?= $filaEquipo['pp'] ?? 0 ?></div><div class="small text-muted">Récord (G-P)</div></div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($filaEquipo): ?>
        <div class="row g-4 mb-5">
            <div class="col-6 col-md-2"><div class="stat-tile text-center"><span class="stat-icono"><?= icono_balon_img($torneo['deporte'] ?? null, 18) ?></span><div class="fs-4 fw-bold"><?= $filaEquipo['pj'] ?></div><div class="small text-muted">Jugados</div></div></div>
            <div class="col-6 col-md-2"><div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-graph-up-arrow"></i></span><div class="fs-4 fw-bold"><?= $filaEquipo['pf'] ?></div><div class="small text-muted"><?= e(etiqueta_unidad_marcador($torneo['deporte'] ?? null)) ?> a favor</div></div></div>
            <div class="col-6 col-md-2"><div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-graph-down-arrow"></i></span><div class="fs-4 fw-bold"><?= $filaEquipo['pc'] ?></div><div class="small text-muted"><?= e(etiqueta_unidad_marcador($torneo['deporte'] ?? null)) ?> en contra</div></div></div>
            <div class="col-6 col-md-2"><div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-plus-slash-minus"></i></span><div class="fs-4 fw-bold <?= $filaEquipo['dif'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= $filaEquipo['dif'] >= 0 ? '+' : '' ?><?= $filaEquipo['dif'] ?></div><div class="small text-muted">Diferencia</div></div></div>
            <div class="col-6 col-md-2"><div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-percent"></i></span><div class="fs-4 fw-bold"><?= $filaEquipo['porcentaje'] ?>%</div><div class="small text-muted">% Victorias</div></div></div>
            <div class="col-6 col-md-2"><div class="stat-tile text-center"><span class="stat-icono"><i class="bi bi-star-fill"></i></span><div class="fs-4 fw-bold"><?= $filaEquipo['pts'] ?></div><div class="small text-muted">Puntos tabla</div></div></div>
        </div>
        <?php endif; ?>

        <h4 class="mb-3"><?= e(forma_genero($torneo['genero'] ?? null, 'Jugadores', 'Jugadoras')) ?></h4>
        <?php if (empty($jugadoresEquipo)): ?>
            <p class="text-muted small mb-5">Todavía no hay <?= e(mb_strtolower(forma_genero($torneo['genero'] ?? null, 'jugadores', 'jugadoras'))) ?> <?= e(forma_genero($torneo['genero'] ?? null, 'registrados', 'registradas')) ?> para este equipo.</p>
        <?php else: ?>
        <div class="row row-cols-2 row-cols-md-4 g-3 mb-5">
            <?php // Cada tarjeta abre el perfil del jugador: goles, tarjetas, suspensión
                  // y estado de multas. Mismo patrón clicable que las tarjetas de partido. ?>
            <?php foreach ($jugadoresEquipo as $j): ?>
            <div class="col">
                <div class="stat-tile text-center fila-clicable h-100" data-href="<?= e(url_copa('jugador.php?id=' . (int) $j['id'])) ?>">
                    <?php // Con foto, la plantilla deja de ser una lista de números y se
                          // vuelve la promoción reconociéndose. Sin ella se pinta el dorsal
                          // en el círculo, así que la tarjeta se ve igual de completa. ?>
                    <div class="mb-2"><?= foto_jugador($j, 56) ?></div>
                    <div class="fs-5 fw-bold">#<?= e($j['dorsal']) ?></div>
                    <div class="small text-muted"><?= e($j['nombre']) ?></div>
                    <?php if (!empty($j['posicion'])): ?>
                    <div class="badge rounded-pill text-bg-light border small mt-1"><?= e(posicion_label($torneo['deporte'] ?? null, $j['posicion'])) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <h4 class="mb-3">Partidos de <?= e($equipo['nombre']) ?></h4>
        <div class="row row-cols-1 row-cols-lg-2 g-3">
            <?php foreach ($partidosEquipo as $p): $local = $equiposPorId[$p['equipo_local']]; $visit = $equiposPorId[$p['equipo_visitante']]; $jugado = $p['estado'] === 'jugado'; $clicable = true; /* también los pendientes: la ficha muestra hora y cancha */ ?>
            <div class="col">
                <div class="partido-card h-100 <?= $clicable ? 'fila-clicable' : '' ?>" <?= $clicable ? 'data-href="' . e(url_copa('partido.php?id=' . $p['id'])) . '"' : '' ?>>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge-jornada"><?= partido_nombre_fase($p) !== '' ? e(partido_nombre_fase($p)) : 'Jornada ' . (int) $p['jornada'] ?></span>
                        <span class="small text-muted"><?= formatear_fecha_larga($p['fecha']) ?></span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div class="equipo-col"><?= logo_equipo($local, 48) ?><span class="nombre"><?= e($local['nombre']) ?></span></div>
                        <div class="marcador text-center"><?= $jugado ? $p['marcador_local'] . ' - ' . $p['marcador_visitante'] . (partido_texto_penales($p) !== '' ? '<div class="small fw-semibold">' . e(partido_texto_penales($p)) . '</div>' : '') : '<span class="text-muted fs-6">VS</span>' ?></div>
                        <div class="equipo-col"><?= logo_equipo($visit, 48) ?><span class="nombre"><?= e($visit['nombre']) ?></span></div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
