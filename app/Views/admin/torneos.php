<?php if ($accion === 'nuevo' || $accion === 'editar'): ?>
    <div class="d-flex align-items-center gap-2 mb-4">
        <a href="<?= url('admin/torneos.php') ?>" class="btn btn-sm btn-outline-secondary rounded-circle"><i class="bi bi-arrow-left"></i></a>
        <h3 class="mb-0"><?= $accion === 'editar' ? 'Editar copa o liga' : 'Nueva copa o liga' ?></h3>
    </div>

    <?php if (!empty($errores)): ?>
    <div class="alert alert-danger rounded-3">
        <ul class="mb-0 small">
            <?php foreach ($errores as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="card-suave p-4" style="max-width:860px;">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?= $torneoEditar['id'] ?? 0 ?>">

        <h6 class="text-uppercase small fw-bold text-muted mb-3">Datos básicos</h6>
        <div class="row g-3 mb-4">
            <div class="col-md-7">
                <label class="form-label small fw-semibold">Nombre de la copa o liga</label>
                <input type="text" name="nombre" id="campoNombre" class="form-control" value="<?= e($torneoEditar['nombre'] ?? '') ?>" required placeholder="Ej. Papifútbol Masculino 2026">
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">URL de la copa o liga</label>
                <div class="input-group">
                    <span class="input-group-text small">/</span>
                    <input type="text" name="slug" id="campoSlug" class="form-control" value="<?= e($torneoEditar['slug'] ?? '') ?>" placeholder="se genera automático" data-predeterminado="<?= !empty($torneoEditar['es_predeterminado']) ? '1' : '0' ?>" data-origen="<?= e(SITE_ORIGIN . BASE_URL) ?>">
                </div>
                <div class="form-text">Solo letras, números y guiones. Tu copa o liga quedará en: <strong id="previewUrlCopa"><?= !empty($torneoEditar['es_predeterminado']) ? e(SITE_ORIGIN . BASE_URL . '/') : e(SITE_ORIGIN . BASE_URL . '/' . ($torneoEditar['slug'] ?? '') . '/') ?></strong></div>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Deporte</label>
                <select name="deporte" id="selectDeporte" class="form-select">
                    <?php foreach (DEPORTES as $claveDeporte => $datosDeporte): ?>
                    <option value="<?= e($claveDeporte) ?>" <?= $deportePorDefecto === $claveDeporte ? 'selected' : '' ?>><?= e($datosDeporte['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Define los valores iniciales de empates y puntos abajo, y el catálogo de eventos (goles/puntos, tarjetas/faltas) de cada partido.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Género</label>
                <select name="genero" class="form-select">
                    <option value="mixto" <?= $generoPorDefecto === 'mixto' ? 'selected' : '' ?>>Mixto / no aplica</option>
                    <option value="femenino" <?= $generoPorDefecto === 'femenino' ? 'selected' : '' ?>>Femenino</option>
                    <option value="masculino" <?= $generoPorDefecto === 'masculino' ? 'selected' : '' ?>>Masculino</option>
                </select>
                <div class="form-text">Ajusta "entrenador/a", "jugador/a", etc. en todo el sitio.</div>
            </div>

            <?php
            // Modalidad + duración de periodo: definen cuántos minutos dura cada tiempo/
            // cuarto (cronómetro y transmisión en vivo). El JS de app.js sugiere la
            // duración reglamentaria al elegir la modalidad; el organizador puede
            // sobreescribirla (muchas ligas amateur juegan tiempos más cortos).
            $modalidadActual = (string) ($torneoEditar['modalidad'] ?? '');
            $duracionActual = (int) ($torneoEditar['duracion_periodo_min'] ?? 0);
            ?>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Modalidad</label>
                <select name="modalidad" id="selectModalidad" class="form-select">
                    <?php foreach (MODALIDADES_POR_DEPORTE as $dep => $catalogo): foreach ($catalogo as $clave => $m): ?>
                    <option value="<?= e($clave) ?>" data-deporte="<?= e($dep) ?>" data-duracion="<?= (int) $m['duracion_min'] ?>" <?= $modalidadActual === $clave ? 'selected' : '' ?>><?= e($m['label']) ?></option>
                    <?php endforeach; endforeach; ?>
                </select>
                <div class="form-text">Fútbol: 11, 7 o sala/5. Basketball: FIBA o estilo NBA. Voleibol: 6x6 a 5 o 3 sets, o playa.</div>
            </div>
            <div class="col-md-6" data-solo-con-reloj>
                <label class="form-label small fw-semibold">Minutos por tiempo/cuarto</label>
                <input type="number" name="duracion_periodo_min" id="campoDuracionPeriodo" class="form-control" min="1" max="90" value="<?= $duracionActual > 0 ? $duracionActual : '' ?>" placeholder="Reglamentario de la modalidad">
                <div class="form-text">Déjalo vacío para usar el reglamentario. Cámbialo si tu liga juega tiempos distintos (ej. cuartos de 15 min).</div>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Subtítulo</label>
                <input type="text" name="subtitulo" class="form-control" placeholder="Ej. Liga Municipal de Verano" value="<?= e($torneoEditar['subtitulo'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Temporada</label>
                <input type="text" name="temporada" class="form-control" placeholder="Ej. 2026" value="<?= e($torneoEditar['temporada'] ?? '') ?>">
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Descripción</label>
                <textarea name="descripcion" class="form-control" rows="2" placeholder="Ej. Ocho equipos, una vuelta de temporada regular y el sueño de levantar la copa."><?= e($torneoEditar['descripcion'] ?? '') ?></textarea>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Frase del hero (portada)</label>
                <input type="text" name="hero_frase" class="form-control" placeholder="Ej. Pasión, esfuerzo y comunidad en cada jornada" value="<?= e($torneoEditar['hero_frase'] ?? '') ?>">
            </div>
        </div>

        <h6 class="text-uppercase small fw-bold text-muted mb-3">Formato de la competencia</h6>
        <div class="row g-3 mb-4">
            <?php // Liga vs Campeonato: define si la competencia se decide SOLO por puntos
                  // (liga) o si además tiene cuadro de eliminación directa (campeonato).
                  // El JS de app.js muestra/oculta las fases según lo elegido. ?>
            <div class="col-12">
                <label class="form-label small fw-semibold d-block">¿Cómo se define el campeón?</label>
                <div class="row g-2" id="grupoFormatoTorneo">
                    <div class="col-md-4">
                        <input type="radio" class="btn-check" name="modo" value="<?= e(FORMATO_LIGA) ?>" id="modoLiga" <?= $modoPorDefecto === FORMATO_LIGA ? 'checked' : '' ?>>
                        <label class="btn btn-outline-secondary w-100 h-100 text-start p-3 rounded-4" for="modoLiga">
                            <span class="d-block fw-semibold"><i class="bi bi-list-ol me-1"></i>Liga</span>
                            <span class="d-block small text-muted">Todos contra todos y campeón el que termine primero en la tabla. Sin fase final.</span>
                        </label>
                    </div>
                    <div class="col-md-4">
                        <input type="radio" class="btn-check" name="modo" value="<?= e(FORMATO_CAMPEONATO) ?>" id="modoCampeonato" <?= $modoPorDefecto === FORMATO_CAMPEONATO ? 'checked' : '' ?>>
                        <label class="btn btn-outline-secondary w-100 h-100 text-start p-3 rounded-4" for="modoCampeonato">
                            <span class="d-block fw-semibold"><i class="bi bi-trophy me-1"></i>Liga con fase final</span>
                            <span class="d-block small text-muted">Todos contra todos igual que la liga, y al terminar la tabla los mejores juegan cuartos, semifinal, tercer lugar y final.</span>
                        </label>
                    </div>
                    <div class="col-md-4">
                        <input type="radio" class="btn-check" name="modo" value="<?= e(FORMATO_GRUPOS) ?>" id="modoGrupos" <?= $modoPorDefecto === FORMATO_GRUPOS ? 'checked' : '' ?>>
                        <label class="btn btn-outline-secondary w-100 h-100 text-start p-3 rounded-4" for="modoGrupos">
                            <span class="d-block fw-semibold"><i class="bi bi-diagram-3 me-1"></i>Grupos + eliminación</span>
                            <span class="d-block small text-muted">Estilo mundial: 16 equipos en 4 grupos de 4, juegan entre ellos y los mejores cruzan a cuartos, semis y final.</span>
                        </label>
                    </div>
                </div>
                <div class="form-text mt-2">
                    <i class="bi bi-info-circle me-1"></i>Los dos primeros juegan todos contra todos: con 16 equipos son 120 partidos.
                    Con grupos son 24, porque cada equipo solo juega contra los de su grupo. Elegí grupos si tenés pocas fechas.
                </div>
            </div>

            <?php // --- Configuración de los grupos ---
                  // Solo se usa en el formato de grupos; el JS de app.js muestra u oculta
                  // este bloque junto con el de las fases. ?>
            <div class="col-12" id="grupoConfigGrupos">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">¿Cuántos grupos?</label>
                        <?php // Se fuerza dentro del rango: las copas que no usan grupos
                              // tienen num_grupos = 0, y un 0 con min="2" haría que el
                              // navegador cancele el guardado sin decir por qué. ?>
                        <input type="number" min="2" max="26" name="num_grupos" class="form-control" value="<?= (int) max(2, min(26, (int) ($torneoEditar['num_grupos'] ?? 4) ?: 4)) ?>">
                        <div class="form-text">Con 16 equipos, 4 grupos dan grupos de 4.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">¿Cuántos pasan por grupo?</label>
                        <input type="number" min="1" max="8" name="clasifican_por_grupo" class="form-control" value="<?= (int) max(1, min(8, (int) ($torneoEditar['clasifican_por_grupo'] ?? 2) ?: 2)) ?>">
                        <div class="form-text">Lo habitual son 2: con 4 grupos dan 8 y salen cuartos.</div>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="small text-muted pb-2">
                            <i class="bi bi-shuffle me-1"></i>El sorteo de los grupos se hace desde la pantalla de Equipos,
                            marcando antes quiénes son cabeza de serie.
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Número de equipos</label>
                <input type="number" min="2" name="num_equipos" class="form-control" value="<?= e((string) ($torneoEditar['num_equipos'] ?? 8)) ?>">
                <div class="form-text">Informativo, se muestra en el sitio.</div>
            </div>
            <?php // Cuántas veces se enfrentan todos entre sí en la temporada regular. Es
                  // lo que usa el generador automático de calendario (Encuentros →
                  // "Generar calendario") para saber cuántas jornadas armar. ?>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Vueltas de la temporada</label>
                <select name="vueltas" class="form-select">
                    <option value="1" <?= $vueltasPorDefecto === 1 ? 'selected' : '' ?>>Una vuelta (todos contra todos)</option>
                    <option value="2" <?= $vueltasPorDefecto === 2 ? 'selected' : '' ?>>Ida y vuelta (doble)</option>
                </select>
                <div class="form-text">Ida y vuelta: cada par juega dos veces, uno de local en cada partido.</div>
            </div>
            <div class="col-md-4" data-solo-con-reloj>
                <label class="form-label small fw-semibold">¿Permite empates?</label>
                <div class="form-check form-switch mt-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="checkEmpates" name="permite_empates" <?= !empty($torneoEditar['permite_empates']) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="checkEmpates">Sí, esta copa o liga admite empates</label>
                </div>
            </div>
            <?php // Voleibol: la tabla se puntúa con el sistema FIVB, no con puntos fijos por
                  // resultado. El JS de app.js muestra este bloque en lugar del de puntos. ?>
            <div class="col-12 d-none" data-solo-voleibol>
                <div class="alert alert-info rounded-4 border-0 small mb-0">
                    <i class="bi bi-info-circle me-1"></i><strong>Tabla con el sistema FIVB:</strong>
                    ganar 3-0 o 3-1 da 3 puntos y el perdedor 0; ganar 3-2 da 2 puntos y el perdedor se lleva 1
                    (igual a tres sets: 2-0 = 3 y 0, 2-1 = 2 y 1). Desempate: partidos ganados, puntos,
                    cociente de sets y cociente de puntos. No hay empates.
                </div>
            </div>
            <div class="col-12" data-solo-con-reloj>
                <label class="form-label small fw-semibold">Puntos por resultado</label>
                <div class="row g-2">
                    <div class="col-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Victoria</span>
                            <input type="number" min="0" name="puntos_victoria" id="campoPtsVictoria" class="form-control" value="<?= e((string) ($torneoEditar['puntos_victoria'] ?? 2)) ?>">
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Empate</span>
                            <input type="number" min="0" name="puntos_empate" id="campoPtsEmpate" class="form-control" value="<?= e((string) ($torneoEditar['puntos_empate'] ?? 0)) ?>">
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Derrota</span>
                            <input type="number" min="0" name="puntos_derrota" id="campoPtsDerrota" class="form-control" value="<?= e((string) ($torneoEditar['puntos_derrota'] ?? 1)) ?>">
                        </div>
                    </div>
                </div>
            </div>
            <?php // --- Premio de portería menos vencida: quiénes compiten ---
                  // Cada reglamento lo dice distinto (Somos Hall: "de los cuatro mejor
                  // clasificados"). Basketball: es la "mejor defensa"; voleibol no aplica. ?>
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold" for="campoPorteriaAlcance"><i class="bi bi-shield-check me-1"></i>Portería menos vencida: ¿quiénes compiten?</label>
                <select name="porteria_alcance" id="campoPorteriaAlcance" class="form-select">
                    <?php foreach (PORTERIA_ALCANCES as $n): ?>
                    <option value="<?= $n ?>" <?= (int) ($torneoEditar['porteria_alcance'] ?? 0) === $n ? 'selected' : '' ?>><?= e(porteria_alcance_texto($n)) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Según tu reglamento. Los goles cuentan de todo el torneo; los partidos por W.O. no cuentan.</div>
            </div>
            <?php // --- Disciplina: multas por tarjeta y control de morosos ---
                  // Con ambas tarifas en 0, toda la función de sanciones queda oculta:
                  // una liga que no cobra multas no debería ver pantallas de dinero. ?>
            <div class="col-12">
                <hr class="my-2">
                <label class="form-label small fw-semibold d-block mb-1"><i class="bi bi-cash-coin me-1"></i>Multas por tarjeta (opcional)</label>
                <p class="form-text mt-0 mb-2">Si tu liga cobra por tarjeta, pon los montos aquí. La multa se genera sola al registrar la tarjeta y el jugador queda en deuda hasta pagarla. Déjalos en 0 si no cobras multas.</p>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold">Moneda</label>
                <input type="text" name="moneda" class="form-control" maxlength="4" value="<?= e((string) ($torneoEditar['moneda'] ?? 'Q')) ?>" placeholder="Q">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold">Multa por amarilla</label>
                <input type="number" min="0" step="0.01" name="multa_amarilla" class="form-control" value="<?= e((string) ($torneoEditar['multa_amarilla'] ?? 0)) ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold">Multa por roja</label>
                <input type="number" min="0" step="0.01" name="multa_roja" class="form-control" value="<?= e((string) ($torneoEditar['multa_roja'] ?? 0)) ?>">
            </div>

            <?php // --- Inscripciones ---
                  // El interruptor que congela las plantillas. Se deja aquí arriba, junto
                  // a lo que define la competencia, porque cerrar inscripciones es una
                  // decisión de temporada y no un ajuste de trámite. ?>
            <div class="col-12">
                <hr class="my-2">
                <label class="form-label small fw-semibold d-block mb-1"><i class="bi bi-lock me-1"></i>Inscripciones</label>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="inscripciones_abiertas" value="1" id="chkInscripciones"
                           <?= !isset($torneoEditar['inscripciones_abiertas']) || !empty($torneoEditar['inscripciones_abiertas']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="chkInscripciones">
                        Los capitanes pueden modificar su plantilla
                        <span class="d-block small text-muted">
                            Desmárcalo cuando cierre el registro: las plantillas quedan congeladas para ellos
                            y solo tú puedes agregar, corregir o dar de baja jugadores. Tú nunca te bloqueas.
                        </span>
                    </label>
                </div>
            </div>

            <?php // --- Cuotas de la liga ---
                  // Cada liga cobra distinto: hay quien solo cobra inscripción, quien
                  // cobra arbitraje por fecha y quien no cobra nada. Por eso son montos
                  // configurables y no algo fijo en el código; en cero no se cobra y la
                  // pantalla de Cuentas ni siquiera ofrece generar ese cargo. ?>
            <div class="col-12">
                <hr class="my-2">
                <label class="form-label small fw-semibold d-block mb-1"><i class="bi bi-wallet2 me-1"></i>Cuotas de la liga (opcional)</label>
                <p class="form-text mt-0 mb-2">Con esto la app lleva el estado de cuenta de cada equipo: la inscripción se cobra una vez y el arbitraje por cada encuentro jugado. Déjalos en 0 si tu liga no cobra.</p>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold">Inscripción por equipo</label>
                <input type="number" min="0" step="0.01" name="cuota_inscripcion" class="form-control" value="<?= e((string) ($torneoEditar['cuota_inscripcion'] ?? 0)) ?>">
                <div class="form-text">Monto único al inicio de la temporada.</div>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold">Arbitraje por partido</label>
                <input type="number" min="0" step="0.01" name="cuota_arbitraje" class="form-control" value="<?= e((string) ($torneoEditar['cuota_arbitraje'] ?? 0)) ?>">
                <div class="form-text">Lo que paga CADA equipo por cada encuentro que juega.</div>
            </div>
            <div class="col-12 col-md-4">
                <div class="form-check mt-md-4">
                    <input class="form-check-input" type="checkbox" name="multas_al_equipo" value="1" id="chkMultasAlEquipo"
                           <?= !isset($torneoEditar['multas_al_equipo']) || !empty($torneoEditar['multas_al_equipo']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="chkMultasAlEquipo">
                        Las multas suman al saldo del equipo
                        <span class="d-block small text-muted">La multa sigue siendo del jugador y lo bloquea a él, pero aparece en la cuenta del equipo: en la práctica el capitán junta y paga.</span>
                    </label>
                </div>
            </div>

            <?php // --- Suspensiones por partidos (independiente de las multas) --- ?>
            <div class="col-12">
                <hr class="my-2">
                <label class="form-label small fw-semibold d-block mb-1"><i class="bi bi-person-x me-1"></i>Suspensiones por partidos (opcional)</label>
                <p class="form-text mt-0 mb-2">Quién se pierde el próximo partido. La app lleva la cuenta sola y no deja alinear al suspendido. Deja en 0 lo que tu liga no aplique.</p>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold">Partidos que pierde por roja</label>
                <input type="number" min="0" max="10" name="partidos_suspension_roja" class="form-control" value="<?= e((string) ($torneoEditar['partidos_suspension_roja'] ?? 0)) ?>">
                <div class="form-text">Lo habitual es 1.</div>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold">Amarillas para suspender</label>
                <input type="number" min="0" max="20" name="amarillas_para_suspension" class="form-control" value="<?= e((string) ($torneoEditar['amarillas_para_suspension'] ?? 0)) ?>">
                <div class="form-text">Lo habitual es 4. Se acumulan durante todo el torneo.</div>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold">Partidos que pierde por acumulación</label>
                <input type="number" min="0" max="10" name="partidos_suspension_amarillas" class="form-control" value="<?= e((string) ($torneoEditar['partidos_suspension_amarillas'] ?? 1)) ?>">
                <div class="form-text">Se aplica al llegar a 4, 8, 12…</div>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="sancion_bloquea" value="1" id="chkSancionBloquea" <?= !isset($torneoEditar['sancion_bloquea']) || !empty($torneoEditar['sancion_bloquea']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="chkSancionBloquea">
                        Impedir que un jugador con multa pendiente sea alineado
                        <span class="d-block small text-muted">Si lo desmarcas, la app solo advierte y tú decides si lo dejas jugar.</span>
                    </label>
                </div>
            </div>

            <div class="col-12" id="grupoFasesPlayoff">
                <hr class="my-2">
                <label class="form-label small fw-semibold d-block">Fase final</label>
                <p class="form-text mt-0 mb-2">Qué rondas se juegan después de la temporada regular, con los mejores de la tabla.</p>
                <?php $fasesGuardadas = $torneoEditar['fases_playoff'] ?? ['semifinal', 'tercer_lugar', 'final']; ?>
                <?php foreach (FASES_PLAYOFF_CATALOGO as $f): ?>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="fases_playoff[]" value="<?= e($f) ?>" id="fase-<?= e($f) ?>" <?= in_array($f, $fasesGuardadas, true) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="fase-<?= e($f) ?>"><?= e(FASES_LABEL[$f]) ?></label>
                </div>
                <?php endforeach; ?>
                <div class="form-text">Marca solo las que de verdad se juegan. Con 4 clasificados: semifinal, tercer lugar y final.</div>
            </div>
        </div>

        <h6 class="text-uppercase small fw-bold text-muted mb-3">Fechas, sede y estilo</h6>
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Fecha de inicio</label>
                <input type="date" name="fecha_inicio" class="form-control" value="<?= e($torneoEditar['fecha_inicio'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Fecha de fin</label>
                <input type="date" name="fecha_fin" class="form-control" value="<?= e($torneoEditar['fecha_fin'] ?? '') ?>"<?= !empty($licenciaFormulario) ? ' max="' . e($licenciaFormulario) . '"' : '' ?>>
                <?php if (!empty($licenciaFormulario)): ?>
                <div class="form-text"><i class="bi bi-calendar-range me-1"></i>Tu licencia cubre hasta el <?= e(licencia_fecha_legible($licenciaFormulario)) ?>.</div>
                <?php endif; ?>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Formato</label>
                <input type="text" name="formato" class="form-control" placeholder="Ej. Fase de grupos + eliminación directa" value="<?= e($torneoEditar['formato'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Sede principal</label>
                <input type="text" name="sede_principal" class="form-control" placeholder="Ej. Polideportivo Municipal, Ciudad Capital" value="<?= e($torneoEditar['sede_principal'] ?? '') ?>">
            </div>
            <?php // Redes de la copa. Todas opcionales: las que se dejen vacías no
                  // aparecen en el sitio público. El grupo de WhatsApp suele ser el canal
                  // real con los delegados, por eso está junto a las demás. ?>
            <div class="col-12">
                <label class="form-label small fw-semibold d-block mb-1"><i class="bi bi-share me-1"></i>Redes de la copa (opcionales)</label>
                <p class="form-text mt-0 mb-2">Solo aparecen en el sitio público las que llenes.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1" for="redInstagram"><i class="bi bi-instagram me-1"></i>Instagram</label>
                        <input type="url" name="instagram" id="redInstagram" class="form-control" placeholder="https://instagram.com/tu_copa" value="<?= e($torneoEditar['instagram'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1" for="redFacebook"><i class="bi bi-facebook me-1"></i>Facebook</label>
                        <input type="url" name="facebook" id="redFacebook" class="form-control" placeholder="https://facebook.com/tu_copa" value="<?= e($torneoEditar['facebook'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1" for="redTiktok"><i class="bi bi-tiktok me-1"></i>TikTok</label>
                        <input type="url" name="tiktok" id="redTiktok" class="form-control" placeholder="https://tiktok.com/@tu_copa" value="<?= e($torneoEditar['tiktok'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1" for="redWhatsapp"><i class="bi bi-whatsapp me-1"></i>WhatsApp</label>
                        <?php // No es type="url" a propósito: aquí se acepta un número suelto. ?>
                        <input type="text" name="whatsapp" id="redWhatsapp" class="form-control" placeholder="5512 3456 o el enlace del grupo" value="<?= e($torneoEditar['whatsapp'] ?? '') ?>">
                        <div class="form-text">Puedes poner el número tal cual o pegar el enlace de invitación al grupo. Si son 8 dígitos se asume Guatemala.</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Color primario</label>
                <input type="color" name="color_primario" class="form-control form-control-color w-100" value="<?= e($torneoEditar['color_primario'] ?? '#e8410c') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Color secundario</label>
                <input type="color" name="color_secundario" class="form-control form-control-color w-100" value="<?= e($torneoEditar['color_secundario'] ?? '#ffb300') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Color acento</label>
                <input type="color" name="color_acento" class="form-control form-control-color w-100" value="<?= e($torneoEditar['color_acento'] ?? '#ff7a00') ?>">
            </div>
            <?php // --- Reglamento del campeonato en PDF ---
                  // Se muestra en el sitio público para que jugadores y equipos lo
                  // consulten desde el celular, y se puede quitar sin borrar la copa. ?>
            <div class="col-12">
                <hr class="my-2">
                <label class="form-label small fw-semibold"><i class="bi bi-file-earmark-pdf me-1"></i>Reglamento del campeonato (PDF, opcional)</label>
                <input type="file" name="reglamento" class="form-control" accept="application/pdf,.pdf">
                <div class="form-text">Máximo 15MB. Aparecerá como una sección propia en el sitio público, para que los equipos puedan leerlo o descargarlo.</div>

                <?php if (!empty($torneoEditar['reglamento'])): ?>
                <div class="d-flex align-items-center gap-2 flex-wrap mt-2 p-2 rounded-3" style="background:rgba(var(--color-primario-rgb),.06);">
                    <i class="bi bi-file-earmark-pdf-fill text-danger fs-5"></i>
                    <span class="small flex-grow-1 text-truncate" style="min-width:0;">
                        <?= e(trim((string) ($torneoEditar['reglamento_nombre'] ?? '')) !== '' ? $torneoEditar['reglamento_nombre'] : 'Reglamento cargado') ?>
                    </span>
                    <a href="<?= e(url_reglamento($torneoEditar)) ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye me-1"></i>Ver</a>
                    <?php // Mismo patrón que las imágenes: una X con confirmación, y el
                          // borrado se aplica al guardar para poder deshacerlo. ?>
                    <span class="vista-previa-item vista-previa-item--linea">
                        <?= boton_quitar_archivo('quitar_reglamento', 'el reglamento', 'La sección del reglamento dejará de aparecer en el sitio público. Se aplica al guardar.') ?>
                    </span>
                    <?php // El enlace de deshacer tiene que ser HERMANO de la miniatura:
                          // el JS lo busca dentro del mismo contenedor. ?>
                    <?= enlace_deshacer_quitar() ?>
                </div>
                <div class="form-text">Si subes otro PDF, reemplaza al actual.</div>
                <?php endif; ?>
            </div>

            <div class="col-12">
                <hr class="my-2">
                <label class="form-label small fw-semibold">Escudo o logo de la copa o liga (opcional)</label>
                <input type="file" name="logo" class="form-control" accept=".png,.webp,.jpg,.jpeg" data-vista-previa="previewLogoTorneo">
                <div class="form-text">
                    <i class="bi bi-magic me-1"></i><strong>Súbelo sin fondo</strong> (PNG con fondo transparente). Sale en el sitio, al compartir el enlace y en el encabezado de todos los reportes impresos.
                    Si tu escudo tiene fondo, quítaselo gratis en remove.bg o en Canva ("Quitar fondo").
                </div>
                <?php if (!empty($escudoConFondo)): ?>
                <div class="alert alert-warning small py-2 mt-2 mb-0 d-flex gap-2 align-items-start">
                    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                    <div><?= e(MENSAJE_ESCUDO_SIN_FONDO) ?></div>
                </div>
                <?php endif; ?>
                <div class="vista-previa-subida mt-2" id="previewLogoTorneo" data-vacio="Aún no has subido un logo: se mostrará el balón del deporte.">
                    <?php if (!empty($torneoEditar['logo'])): ?>
                    <figure class="vista-previa-item mb-0">
                        <img src="<?= e(url_imagen((string) $torneoEditar['logo'])) ?>" alt="Logo actual">
                        <?= boton_quitar_archivo('quitar_logo', 'el logo', 'Volverá a mostrarse el balón del deporte. Se aplica al guardar.') ?>
                        <figcaption>Logo actual</figcaption>
                    </figure>
                    <?= enlace_deshacer_quitar() ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-degradado rounded-pill px-4">Guardar</button>
            <a href="<?= url('admin/torneos.php') ?>" class="btn btn-outline-secondary rounded-pill px-4">Cancelar</a>
        </div>
    </form>

<?php else: ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-0">Mis Copas y Ligas (<?= count($torneos) ?>)</h3>
            <?php if ($limiteTorneos !== null): ?>
            <p class="text-muted small mb-0 mt-1">
                <i class="bi bi-ticket-perforated me-1"></i>Has usado <?= $torneosCreados ?> de <?= $limiteTorneos ?> <?= $limiteTorneos === 1 ? 'copa o liga autorizada' : 'copas o ligas autorizadas' ?>.
            </p>
            <?php endif; ?>
        </div>
        <div class="d-flex gap-2 flex-wrap">
        <?php if (es_superadmin($usuarioSesion ?? null)): ?>
        <form method="post" class="mb-0" data-confirm="Se creará la «Copa Voleibol Demo» con 8 equipos, plantillas y resultados inventados. ¿Continuamos?">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="accion" value="crear_demo_voleibol">
            <button type="submit" class="btn btn-outline-secondary rounded-pill px-3"><?= icono_balon_img('voleibol', 18) ?> Copa demo de voleibol</button>
        </form>
        <?php endif; ?>
        <?php if ($puedeCrearTorneo): ?>
        <a href="<?= url('admin/torneos.php?accion=nuevo') ?>" class="btn btn-degradado rounded-pill px-3"><i class="bi bi-plus-lg me-1"></i>Nueva copa o liga</a>
        <?php else: ?>
        <button type="button" class="btn btn-degradado rounded-pill px-3 disabled" disabled title="<?= e(mensaje_limite_torneos($limiteTorneos)) ?>"><i class="bi bi-lock me-1"></i>Nueva copa o liga</button>
        <?php endif; ?>
        </div>
    </div>

    <?php if (!$puedeCrearTorneo): ?>
    <div class="alert alert-warning rounded-4 border-0 shadow-sm d-flex align-items-start gap-2">
        <i class="bi bi-exclamation-triangle-fill mt-1"></i>
        <div>
            <div class="fw-semibold">Sin cupo disponible</div>
            <div class="small"><?= e(mensaje_limite_torneos($limiteTorneos)) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <?php
    // "Mis copas" agrupadas por deporte: una card por deporte con su balón y, al tocarla, se
    // despliegan sus copas como antes. Con muchas copas la lista plana se volvía larga y
    // mezclaba deportes. Se abre sola la del deporte de la copa activa, o la única que haya.
    $copasPorDeporte = [];
    foreach (array_keys(DEPORTES) as $claveDeporte) {
        foreach ($torneos as $t) {
            if (deporte_clave($t['deporte'] ?? null) === $claveDeporte) {
                $copasPorDeporte[$claveDeporte][] = $t;
            }
        }
    }
    $deporteAbierto = null;
    foreach ($torneos as $t) {
        if (($_SESSION['torneo_activo_id'] ?? null) === $t['id']) {
            $deporteAbierto = deporte_clave($t['deporte'] ?? null);
        }
    }
    if ($deporteAbierto === null && count($copasPorDeporte) === 1) {
        $deporteAbierto = array_key_first($copasPorDeporte);
    }
    ?>
    <?php if (empty($copasPorDeporte)): ?>
    <div class="card-suave p-4 text-center text-muted">Todavía no tienes copas ni ligas. Crea la primera con el botón de arriba.</div>
    <?php else: ?>
    <div id="gruposDeporte">
        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-3 mb-4">
            <?php foreach ($copasPorDeporte as $claveDeporte => $copasDeporte): $abierto = $deporteAbierto === $claveDeporte; ?>
            <div class="col">
                <button type="button" class="card-suave card-deporte w-100 h-100 <?= $abierto ? '' : 'collapsed' ?>"
                        data-bs-toggle="collapse" data-bs-target="#copas-<?= e($claveDeporte) ?>"
                        aria-expanded="<?= $abierto ? 'true' : 'false' ?>" aria-controls="copas-<?= e($claveDeporte) ?>">
                    <?= icono_balon_img($claveDeporte, 56, 'card-deporte__balon') ?>
                    <span class="card-deporte__nombre"><?= e(DEPORTES[$claveDeporte]['nombre']) ?></span>
                    <span class="card-deporte__cuenta"><?= count($copasDeporte) ?> <?= count($copasDeporte) === 1 ? 'copa o liga' : 'copas y ligas' ?></span>
                    <i class="bi bi-chevron-down card-deporte__flecha"></i>
                </button>
            </div>
            <?php endforeach; ?>
        </div>

        <?php foreach ($copasPorDeporte as $claveDeporte => $copasDeporte): ?>
        <div class="collapse <?= $deporteAbierto === $claveDeporte ? 'show' : '' ?>" id="copas-<?= e($claveDeporte) ?>" data-bs-parent="#gruposDeporte">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="mb-0 d-flex align-items-center gap-2"><?= icono_balon_img($claveDeporte, 24) ?><?= e(DEPORTES[$claveDeporte]['nombre']) ?></h5>
                <?php if ($puedeCrearTorneo): ?>
                <a href="<?= url('admin/torneos.php?accion=nuevo&deporte=' . $claveDeporte) ?>" class="btn btn-sm btn-outline-secondary rounded-pill"><i class="bi bi-plus-lg me-1"></i>Nueva de <?= e(DEPORTES[$claveDeporte]['nombre_minuscula']) ?></a>
                <?php endif; ?>
            </div>
            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3 mb-4">
                <?php foreach ($copasDeporte as $t): ?>
                <div class="col">
                    <div class="card-suave p-3 h-100 d-flex flex-column <?= ($_SESSION['torneo_activo_id'] ?? null) === $t['id'] ? 'border border-2' : '' ?>" style="<?= ($_SESSION['torneo_activo_id'] ?? null) === $t['id'] ? 'border-color:var(--color-primario) !important;' : '' ?>">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="badge rounded-pill text-bg-light border small"><?= torneo_es_liga($t) ? '<i class="bi bi-list-ol me-1"></i>Liga' : '<i class="bi bi-trophy me-1"></i>Liga con fase final' ?></span>
                            <?php if (torneo_vueltas($t) === 2): ?><span class="badge rounded-pill text-bg-light border small"><i class="bi bi-arrow-left-right me-1"></i>Ida y vuelta</span><?php endif; ?>
                            <?php if (($t['genero'] ?? 'mixto') !== 'mixto'): ?><span class="badge rounded-pill text-bg-light border small"><?= $t['genero'] === 'femenino' ? 'Femenino' : 'Masculino' ?></span><?php endif; ?>
                            <?php if (!$t['activo']): ?><span class="badge rounded-pill text-bg-secondary small">Inactiva</span><?php endif; ?>
                            <?php if ($t['es_predeterminado']): ?><span class="badge rounded-pill text-bg-warning small">Predeterminada</span><?php endif; ?>
                            <?php $estadoT = licencia_estado($t); ?>
                            <?php if ($estadoT === LICENCIA_FINALIZADA): ?><span class="badge rounded-pill text-bg-dark small"><i class="bi bi-flag-fill me-1"></i>Finalizada</span>
                            <?php elseif ($estadoT === LICENCIA_VENCIDA): ?><span class="badge rounded-pill text-bg-danger small"><i class="bi bi-lock-fill me-1"></i>Licencia vencida</span>
                            <?php elseif (in_array($estadoT, [LICENCIA_POR_VENCER, LICENCIA_EN_GRACIA], true)): ?><span class="badge rounded-pill text-bg-warning small"><i class="bi bi-hourglass-split me-1"></i>Por vencer</span>
                            <?php endif; ?>
                        </div>
                        <div class="fw-semibold mb-1"><?= e($t['nombre']) ?></div>
                        <?php // min-width:0 en el <code> es lo que permite que la URL larga se
                              // trunque con "..." dentro de la tarjeta: sin él, un flex item no
                              // encoge por debajo de su contenido y la URL empujaba el ancho de
                              // toda la página en el teléfono (se veía cortada y con scroll lateral). ?>
                        <?php // Los estilos de truncado van INLINE a propósito: son la garantía de que
                              // la URL larga jamás ensanche la tarjeta en el teléfono, aunque el
                              // navegador tenga una hoja de estilos vieja en caché. ?>
                        <div class="d-flex align-items-center gap-1 mb-1" style="min-width:0;max-width:100%;">
                            <code class="small flex-grow-1" style="display:block;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e(url_copa_de($t)) ?></code>
                            <button type="button" class="btn btn-sm btn-link p-0 ms-1 flex-shrink-0 btn-copiar-url" data-url="<?= e(url_copa_de($t)) ?>" title="Copiar enlace"><i class="bi bi-clipboard"></i></button>
                        </div>
                        <div class="d-flex align-items-center gap-1 mb-3">
                            <span class="small text-muted">Código:</span>
                            <code class="small fw-bold"><?= e($t['codigo']) ?></code>
                            <button type="button" class="btn btn-sm btn-link p-0 ms-1 btn-copiar-url" data-url="<?= e($t['codigo']) ?>" title="Copiar código"><i class="bi bi-clipboard"></i></button>
                            <?php // Las comillas van como &quot; y NO como \" — la barra invertida
                                  // es un escape de PHP, no de HTML: el navegador cerraba el
                                  // atributo en la primera comilla y el mensaje se cortaba. ?>
                            <form method="post" data-confirm="¿Generar un código nuevo para &quot;<?= e($t['nombre']) ?>&quot;? El código anterior dejará de funcionar." class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="accion" value="regenerar_codigo">
                                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-link p-0 ms-1 text-muted" title="Generar código nuevo"><i class="bi bi-arrow-repeat"></i></button>
                            </form>
                        </div>
                        <?php if (!empty($t['licencia_hasta'])): ?>
                        <div class="small text-muted mb-2"><i class="bi bi-calendar-range me-1"></i>Licencia hasta el <?= e(licencia_fecha_legible((string) $t['licencia_hasta'])) ?></div>
                        <?php endif; ?>
                        <?php // El super-admin vende más tiempo o reabre desde aquí. Campo vacío = sin límite. ?>
                        <?php if ($esSuperadmin): ?>
                        <div class="d-flex flex-wrap align-items-center gap-1 mb-3">
                            <form method="post" class="d-flex align-items-center gap-1 mb-0">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="accion" value="fijar_licencia">
                                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                <input type="date" name="licencia_hasta" class="form-control form-control-sm" style="max-width:150px;" value="<?= e((string) ($t['licencia_hasta'] ?? '')) ?>" title="Licencia hasta (vacío = sin límite)">
                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Guardar licencia"><i class="bi bi-check-lg"></i></button>
                            </form>
                            <?php if ($estadoT === LICENCIA_FINALIZADA): ?>
                            <form method="post" class="mb-0" data-confirm="¿Reabrir &quot;<?= e($t['nombre']) ?>&quot;? El organizador podrá volver a editarla.">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="accion" value="reabrir_campeonato">
                                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-warning"><i class="bi bi-unlock me-1"></i>Reabrir</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex gap-2 mt-auto flex-wrap">
                            <a href="<?= url('admin/torneos.php?accion=entrar&id=' . $t['id']) ?>" class="btn btn-sm btn-degradado rounded-pill flex-grow-1">Entrar</a>
                            <a href="<?= e(url_copa_de($t)) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Ver"><i class="bi bi-box-arrow-up-right"></i></a>
                            <?php // Editar y eliminar son solo del dueño; en una copa ajena (colaboración o soporte del superadmin) no se ofrecen. ?>
                            <?php if (empty($t['es_colaboracion']) && torneo_editable($t, $esSuperadmin)): ?>
                            <a href="<?= url('admin/torneos.php?accion=editar&id=' . $t['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if (!$t['es_predeterminado'] && empty($t['es_colaboracion'])): ?>
                            <form method="post" data-confirm="¿Eliminar &quot;<?= e($t['nombre']) ?>&quot;? Se borrarán todos sus equipos, partidos y patrocinadores, y no se puede deshacer.">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

<?php endif; ?>
