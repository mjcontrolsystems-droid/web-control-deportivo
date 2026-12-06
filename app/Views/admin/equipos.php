<?php if ($accion === 'nuevo' || $accion === 'editar'): ?>
    <div class="d-flex align-items-center gap-2 mb-4">
        <a href="<?= url('admin/equipos.php') ?>" class="btn btn-sm btn-outline-secondary rounded-circle"><i class="bi bi-arrow-left"></i></a>
        <h3 class="mb-0"><?= $equipoEditar ? 'Editar equipo' : 'Nuevo equipo' ?></h3>
    </div>

    <form method="post" enctype="multipart/form-data" class="card-suave p-4" style="max-width:760px;">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?= $equipoEditar['id'] ?? 0 ?>">

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Nombre del equipo</label>
                <input type="text" name="nombre" class="form-control" value="<?= e($equipoEditar['nombre'] ?? '') ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Ciudad</label>
                <input type="text" name="ciudad" class="form-control" value="<?= e($equipoEditar['ciudad'] ?? '') ?>">
            </div>
            <?php // Qué se ve en el escudo cuando el equipo no subió logo. En blanco lo
                  // decide la app: el número del nombre ("Promoción 45" -> 45) o las
                  // iniciales. El campo existe para los casos que ninguna regla acierta. ?>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Texto del escudo</label>
                <input type="text" name="siglas" class="form-control" maxlength="4"
                       value="<?= e($equipoEditar['siglas'] ?? '') ?>"
                       placeholder="<?= e(siglas_de_equipo($equipoEditar['nombre'] ?? '')) ?>">
                <div class="form-text">Máximo 4 caracteres. Si lo dejas vacío se usa <strong><?= e(siglas_de_equipo($equipoEditar['nombre'] ?? '')) ?></strong>. Solo se ve si el equipo no tiene escudo propio.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Sede / Cancha local</label>
                <input type="text" name="sede" class="form-control" value="<?= e($equipoEditar['sede'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold"><?= e(forma_genero($torneo['genero'] ?? null, 'Entrenador', 'Entrenadora')) ?></label>
                <input type="text" name="entrenador" class="form-control" value="<?= e($equipoEditar['entrenador'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Año de fundación</label>
                <input type="text" name="fundacion" class="form-control" value="<?= e($equipoEditar['fundacion'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Color primario</label>
                <input type="color" name="color_primario" class="form-control form-control-color w-100" value="<?= e($equipoEditar['color_primario'] ?? '#e8410c') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Color secundario</label>
                <input type="color" name="color_secundario" class="form-control form-control-color w-100" value="<?= e($equipoEditar['color_secundario'] ?? '#ffb300') ?>">
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Descripción</label>
                <textarea name="descripcion" class="form-control" rows="3"><?= e($equipoEditar['descripcion'] ?? '') ?></textarea>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Escudo / Logo (opcional)</label>
                <input type="file" name="logo" class="form-control" accept=".png,.jpg,.jpeg,.webp" data-vista-previa="previewLogoEquipo">
                <div class="form-text">Si no subes uno, se generará un escudo automático con las iniciales y colores del equipo.</div>
                <div class="vista-previa-subida mt-2" id="previewLogoEquipo">
                    <?php if (!empty($equipoEditar)): ?>
                    <figure class="vista-previa-item mb-0">
                        <?= logo_equipo($equipoEditar, 72) ?>
                        <?php if (!empty($equipoEditar['logo'])): ?>
                        <?= boton_quitar_archivo('quitar_logo', 'el escudo', 'Volverá al escudo automático con las iniciales y colores del equipo. Se aplica al guardar.') ?>
                        <?php endif; ?>
                        <figcaption><?= !empty($equipoEditar['logo']) ? 'Escudo actual' : 'Escudo automático' ?></figcaption>
                    </figure>
                    <?php if (!empty($equipoEditar['logo'])): ?>
                    <?= enlace_deshacer_quitar() ?>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <?php // --- Plantilla inicial: solo al CREAR ---
                  // Un equipo sin jugadores no puede alinearse ni generar estadísticas,
                  // así que se piden aquí mismo. Al editar no aparece: la plantilla ya se
                  // administra en su propia pantalla. ?>
            <?php if ($accion === 'nuevo'): ?>
            <?php $filasPlantilla = $minimoPlantilla + 3; ?>
            <div class="col-12">
                <hr class="my-2">
                <label class="form-label small fw-semibold d-block mb-1"><i class="bi bi-people me-1"></i><?= e(forma_genero($torneo['genero'] ?? null, 'Jugadores', 'Jugadoras')) ?> del equipo</label>
                <p class="form-text mt-0 mb-2">
                    Esta modalidad juega con <strong><?= (int) $minimoPlantilla ?></strong> en cancha, así que necesitas registrar
                    al menos <strong><?= (int) $minimoPlantilla ?></strong>. Puedes agregar más después desde la pantalla de
                    <?= e(mb_strtolower(forma_genero($torneo['genero'] ?? null, 'jugadores', 'jugadoras'))) ?>. Las filas que dejes vacías se ignoran.
                </p>

                <?php // Salida para las promociones que se inscriben antes de mandar su
                      // nómina: sin poder crear el equipo no se puede armar el calendario. ?>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="sin_plantilla" value="1" id="chkSinPlantilla">
                    <label class="form-check-label small" for="chkSinPlantilla">
                        Este equipo todavía no tiene su listado
                        <span class="d-block text-muted">Se crea vacío y le cargas la plantilla cuando el delegado la mande. Puedes programarle encuentros mientras tanto.</span>
                    </label>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th style="width:90px;">Dorsal</th>
                                <th>Nombre completo</th>
                                <th style="width:190px;">Posición</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($i = 0; $i < $filasPlantilla; $i++): ?>
                            <tr>
                                <td><input type="text" name="jug_dorsal[]" class="form-control form-control-sm" maxlength="3" inputmode="numeric" placeholder="<?= $i + 1 ?>"></td>
                                <td><input type="text" name="jug_nombre[]" class="form-control form-control-sm" placeholder="<?= $i < $minimoPlantilla ? 'Obligatorio' : 'Opcional' ?>"></td>
                                <td>
                                    <select name="jug_posicion[]" class="form-select form-select-sm">
                                        <option value="">Sin definir</option>
                                        <?php foreach (posiciones_catalogo($torneo['deporte'] ?? null) as $clave => $pos): ?>
                                        <option value="<?= e($clave) ?>"><?= e($pos['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-degradado rounded-pill px-4">Guardar equipo</button>
            <a href="<?= url('admin/equipos.php') ?>" class="btn btn-outline-secondary rounded-pill px-4">Cancelar</a>
        </div>
    </form>

<?php else: ?>

    <?php // El capitán ve esta misma pantalla, pero con un solo equipo y sin nada de lo
          // que arma la copa: dar de alta, borrar y sortear grupos son del organizador.
          // El servidor ya lo impide (ver Equipos.php); aquí solo se evita mostrar
          // botones que van a rebotar. ?>
    <?php $esCapitan = !empty($esCapitan); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h3 class="mb-0"><?= $esCapitan ? 'Mi equipo' : 'Equipos (' . count($equipos) . ')' ?></h3>
        <?php if (!$esCapitan): ?>
        <a href="<?= url('admin/equipos.php?accion=nuevo') ?>" class="btn btn-degradado rounded-pill px-3"><i class="bi bi-plus-lg me-1"></i>Nuevo equipo</a>
        <?php endif; ?>
    </div>

    <?php if ($esCapitan): ?>
    <div class="alert alert-info rounded-4 border-0 small">
        <i class="bi bi-info-circle me-1"></i>Aquí actualizas el escudo, los colores y los datos de tu equipo.
        Para agregar o quitar jugadores, entra a tu plantilla con el botón de abajo.
    </div>
    <?php endif; ?>

    <?php // ---------- Crear varios de una vez ----------
          // Una liga de ex alumnos son 16 promociones: cargarlas una por una son 16
          // vueltas por el formulario completo. Aquí se pegan los nombres y ya. ?>
    <?php if (!$esCapitan): ?>
    <div class="card-suave p-4 mb-4">
        <h5 class="mb-1"><i class="bi bi-list-ul me-1"></i>Crear varios equipos de una vez</h5>
        <p class="small text-muted">
            Pega un nombre por línea. Se crean con colores distintos entre sí y sin plantilla;
            el escudo, el color y los jugadores se los cargas después a cada uno.
        </p>
        <form method="post" data-confirm="Se van a crear los equipos de la lista, con colores automáticos. ¿Continuamos?">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="accion" value="crear_varios">
            <textarea name="nombres" class="form-control mb-2" rows="5" required
                      placeholder="Promoción 30&#10;Promoción 36&#10;Promoción 37&#10;Promoción 40"></textarea>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="small text-muted">Los nombres que ya existan se omiten, y si pegas una lista numerada el número se quita solo.</span>
                <button type="submit" class="btn btn-degradado rounded-pill px-4"><i class="bi bi-plus-lg me-1"></i>Crear equipos</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php // ---------- Fase de grupos ----------
          // Solo aparece si la competencia usa el formato de grupos. Junta en una sola
          // pantalla el sorteo, las cabezas de serie y la corrección a mano, porque son
          // tres pasos del mismo momento: armar los grupos antes de que empiece nada. ?>
    <?php if (!empty($tieneGrupos) && !empty($equipos) && !$esCapitan): ?>
    <div class="card-suave p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h5 class="mb-1"><i class="bi bi-diagram-3 me-1"></i>Grupos</h5>
                <p class="small text-muted mb-0">
                    Marca las cabezas de serie y sortea: la app reparte una por grupo para que no caigan juntas.
                    Después puedes corregir a mano el grupo de cualquier equipo.
                </p>
            </div>
            <form method="post" data-confirm="Se van a repartir los <?= count($equipos) ?> equipos en <?= (int) $numGrupos ?> grupos. Si ya habías sorteado, el reparto anterior se pierde. ¿Sorteamos?">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="accion" value="sortear_grupos">
                <button type="submit" class="btn btn-degradado rounded-pill px-3"><i class="bi bi-shuffle me-1"></i>Sortear grupos</button>
            </form>
        </div>

        <?php if (!empty($avisoCuadro)): ?>
        <div class="alert alert-warning rounded-4 border-0 small">
            <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($avisoCuadro) ?>
        </div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="accion" value="guardar_grupos">

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr class="small text-muted">
                            <th>Equipo</th>
                            <th style="width:120px;">Grupo</th>
                            <th style="width:150px;">Cabeza de serie</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($equipos as $eq): ?>
                        <tr>
                            <td class="text-truncate" style="max-width:220px;"><?= e($eq['nombre']) ?></td>
                            <td>
                                <select name="grupo[<?= (int) $eq['id'] ?>]" class="form-select form-select-sm">
                                    <option value="">Sin grupo</option>
                                    <?php foreach (grupos_letras($numGrupos) as $letra): ?>
                                    <option value="<?= e($letra) ?>" <?= strtoupper((string) ($eq['grupo'] ?? '')) === $letra ? 'selected' : '' ?>><?= e($letra) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" name="cabeza_serie[]" value="<?= (int) $eq['id'] ?>" id="cab<?= (int) $eq['id'] ?>" <?= !empty($eq['cabeza_serie']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="cab<?= (int) $eq['id'] ?>">Cabeza de serie</label>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
                <div class="small text-muted">
                    <?php foreach ($porGrupo as $letra => $lista): ?>
                    <span class="badge rounded-pill text-bg-light border me-1">
                        <?= $letra === '' ? 'Sin grupo' : 'Grupo ' . e($letra) ?>: <?= count($lista) ?>
                    </span>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-outline-secondary rounded-pill px-4"><i class="bi bi-check2 me-1"></i>Guardar grupos</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if (empty($equipos)): ?>
    <div class="card-suave p-4 text-center text-muted">
        <i class="bi bi-shield display-6 d-block mb-2"></i>
        Todavía no hay equipos registrados.
    </div>
    <?php else: ?>
    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
        <?php foreach ($equipos as $eq): ?>
        <div class="col">
            <div class="card-suave p-3">
                <div class="d-flex flex-row align-items-center gap-3 mb-2">
                    <?= logo_equipo($eq, 56) ?>
                    <div class="flex-grow-1" style="min-width:0;">
                        <div class="fw-semibold text-truncate"><?= e($eq['nombre']) ?><?php if (!empty($eq['retirado'])): ?> <span class="badge rounded-pill text-bg-secondary align-middle">Retirado</span><?php endif; ?></div>
                        <div class="small text-muted text-truncate"><?= e($eq['ciudad']) ?><?= $eq['entrenador'] !== '' ? ' · ' . e($eq['entrenador']) : '' ?></div>
                    </div>
                </div>
                <div class="d-flex gap-1 flex-wrap">
                    <?php // Botón con texto y no solo icono: la plantilla es el paso natural
                          // después de crear el equipo, no debe quedar escondida. ?>
                    <a href="<?= url('admin/jugadores.php?equipo_id=' . $eq['id']) ?>" class="btn btn-sm btn-outline-secondary flex-grow-1"><i class="bi bi-people me-1"></i><?= e(forma_genero($torneo['genero'] ?? null, 'Jugadores', 'Jugadoras')) ?><?php if (!empty($pendientesPorEquipo[(int) $eq['id']])): ?> <span class="badge rounded-pill text-bg-warning" title="Inscripciones pendientes de aprobar"><?= (int) $pendientesPorEquipo[(int) $eq['id']] ?></span><?php endif; ?></a>
                    <a href="<?= e(url_copa('equipo_reporte.php?id=' . $eq['id'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Reporte del equipo en PDF"><i class="bi bi-file-earmark-text"></i></a>
                    <a href="<?= url('admin/equipos.php?accion=editar&id=' . $eq['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Editar equipo"><i class="bi bi-pencil"></i></a>
                    <?php if (!$esCapitan): ?>
                    <?php if (empty($eq['retirado'])): ?>
                    <form method="post" data-confirm="¿Retirar a <?= e($eq['nombre']) ?> del torneo? Sus encuentros pendientes se darán por perdidos (W.O.) a favor del rival y no clasificará a la fase final. Lo que ya jugó se queda como está.">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="accion" value="retirar">
                        <input type="hidden" name="id" value="<?= $eq['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Retirar del torneo (pendientes por W.O.)"><i class="bi bi-flag"></i></button>
                    </form>
                    <?php else: ?>
                    <form method="post" data-confirm="¿Reincorporar a <?= e($eq['nombre']) ?>? Vuelve a poder clasificar. Los W.O. que se marcaron por el retiro no se quitan solos.">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="accion" value="reincorporar">
                        <input type="hidden" name="id" value="<?= $eq['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-success" title="Reincorporar al torneo"><i class="bi bi-arrow-counterclockwise"></i></button>
                    </form>
                    <?php endif; ?>
                    <form method="post" data-confirm="¿Eliminar a <?= e($eq['nombre']) ?>? Esta acción no se puede deshacer.">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= $eq['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar equipo"><i class="bi bi-trash"></i></button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

<?php endif; ?>
