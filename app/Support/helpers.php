<?php
declare(strict_types=1);

function e(?string $valor): string
{
    return htmlspecialchars($valor ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Sanea una URL externa (patrocinador, Instagram, etc.) antes de usarla en un href.
 * Solo permite http/https; cualquier otro esquema (javascript:, data:, etc.) se descarta,
 * ya que un enlace así podría ejecutar código si alguien le da clic.
 */
function url_externa_segura(?string $url): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return '#';
    }
    $esquema = parse_url($url, PHP_URL_SCHEME);
    if ($esquema !== null && !in_array(strtolower($esquema), ['http', 'https'], true)) {
        return '#';
    }
    return e($url);
}

function iniciales_de(string $nombre): string
{
    $palabras = preg_split('/\s+/', trim($nombre));
    $palabras = array_filter($palabras, fn($p) => mb_strlen($p) > 0);
    $palabras = array_values($palabras);
    if (count($palabras) === 0) {
        return '?';
    }
    if (count($palabras) === 1) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 2));
    }
    return mb_strtoupper(mb_substr($palabras[0], 0, 1) . mb_substr($palabras[count($palabras) - 1], 0, 1));
}

/**
 * Qué se pinta dentro del escudo de un equipo que no subió logo.
 *
 * Cuando el nombre lleva un número, ese número ES el equipo: "Promoción 45" se conoce
 * como la 45, no como "P4" — que era lo que salía al tomar la inicial de cada palabra y
 * no le decía nada a nadie. Lo mismo con "Equipo 7" o "Sala 12".
 *
 * Sin número se usan las iniciales de siempre.
 */
function siglas_de_equipo(string $nombre, string $manual = ''): string
{
    // Lo que escribió el organizador manda. Se recorta a 4 porque más no entra en el
    // círculo, y así el campo no puede romper el diseño por un dedazo.
    $manual = trim($manual);
    if ($manual !== '') {
        return mb_substr($manual, 0, 4);
    }

    if (preg_match_all('/\d+/', $nombre, $coincidencias)) {
        // El más largo: en "Promoción 45 B" interesa el 45, no un dígito suelto.
        $numeros = $coincidencias[0];
        usort($numeros, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $numero = ltrim($numeros[0], '0');
        if ($numero !== '' && mb_strlen($numero) <= 4) {
            return $numero;
        }
    }

    return iniciales_de($nombre);
}

/**
 * Genera un escudo circular en SVG a partir de las siglas y colores del equipo.
 * Se usa como respaldo cuando el equipo no tiene un logo cargado.
 */
function escudo_svg(string $nombre, string $color1 = '#e8410c', string $color2 = '#ffb300', int $size = 96, string $siglas = ''): string
{
    $texto = siglas_de_equipo($nombre, $siglas);
    $iniciales = e($texto);
    $gradId = 'g' . substr(md5($nombre . $color1), 0, 8);
    $c1 = e($color1);
    $c2 = e($color2);

    // Con 3 o 4 caracteres el texto se sale del círculo si no se achica la letra.
    $proporciones = [1 => 0.46, 2 => 0.36, 3 => 0.30, 4 => 0.24];
    $fontSize = (int) round($size * ($proporciones[mb_strlen($texto)] ?? 0.24));

    return <<<SVG
<svg viewBox="0 0 100 100" width="{$size}" height="{$size}" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="{$iniciales}">
    <defs>
        <linearGradient id="{$gradId}" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop offset="0%" stop-color="{$c1}" />
            <stop offset="100%" stop-color="{$c2}" />
        </linearGradient>
    </defs>
    <circle cx="50" cy="50" r="48" fill="url(#{$gradId})" stroke="rgba(255,255,255,.55)" stroke-width="2" />
    <text x="50" y="50" text-anchor="middle" dominant-baseline="central" font-family="Poppins, Arial, sans-serif" font-weight="700" font-size="{$fontSize}" fill="#ffffff">{$iniciales}</text>
</svg>
SVG;
}

/**
 * Las columnas logo/foto guardan el id de la imagen en la tabla `imagenes` (ver app/Support/upload.php),
 * no una ruta de archivo. Esta función arma la URL pública que la sirve.
 */
function url_imagen(string $idImagen): string
{
    return url('imagen.php?id=' . rawurlencode($idImagen));
}

/**
 * Devuelve el HTML (img o svg inline) para el logo de un equipo, usando el escudo generado si no hay logo propio.
 */
function logo_equipo(array $equipo, int $size = 96, string $clase = ''): string
{
    if (!empty($equipo['logo'])) {
        $src = e(url_imagen((string) $equipo['logo']));
        $alt = e($equipo['nombre'] ?? '');
        return "<img src=\"{$src}\" alt=\"{$alt}\" width=\"{$size}\" height=\"{$size}\" class=\"{$clase}\" style=\"object-fit:cover;border-radius:50%;\">";
    }
    $c1 = $equipo['color_primario'] ?? '#e8410c';
    $c2 = $equipo['color_secundario'] ?? '#ffb300';
    return "<span class=\"{$clase}\">" . escudo_svg($equipo['nombre'] ?? '?', $c1, $c2, $size, (string) ($equipo['siglas'] ?? '')) . '</span>';
}

/**
 * Foto del jugador, o su dorsal dentro de un círculo si todavía no tiene.
 *
 * El sustituto no es un icono genérico de persona a propósito: con 240 jugadores, una
 * lista llena de siluetas iguales no dice nada, y el dorsal sí identifica. De paso se ve
 * de un vistazo a quién le falta la foto.
 *
 * La foto va recortada en círculo y con object-fit: cover porque las que manda la gente
 * vienen de todos los tamaños —selfies verticales, recortes de WhatsApp— y sin eso la
 * lista queda desalineada.
 */
function foto_jugador(?array $jugador, int $size = 44, string $clase = '', bool $iconoSinFoto = false): string
{
    $estiloBase = "width:{$size}px;height:{$size}px;border-radius:50%;flex-shrink:0;";

    if (!empty($jugador['foto'])) {
        $src = e(url_imagen((string) $jugador['foto']));
        $alt = e((string) ($jugador['nombre'] ?? ''));
        return "<img src=\"{$src}\" alt=\"{$alt}\" class=\"foto-jugador {$clase}\" style=\"{$estiloBase}object-fit:cover;\">";
    }

    $dorsal = trim((string) ($jugador['dorsal'] ?? ''));
    // En el perfil el dorsal ya va en el título; ahí el círculo muestra un ícono para no repetirlo.
    $texto = $iconoSinFoto
        ? '<i class="bi bi-person-fill"></i>'
        : ($dorsal !== '' ? e($dorsal) : '?');
    $fuente = max(11, (int) round($size * 0.4));

    return "<span class=\"foto-jugador foto-jugador--sin {$clase}\" style=\"{$estiloBase}font-size:{$fuente}px;\">{$texto}</span>";
}

/**
 * Insignia (wordmark) de patrocinador cuando no hay logo cargado.
 */
function badge_patrocinador(array $patrocinador): string
{
    if (!empty($patrocinador['logo'])) {
        $src = e(url_imagen((string) $patrocinador['logo']));
        $alt = e($patrocinador['nombre'] ?? '');
        return "<img src=\"{$src}\" alt=\"{$alt}\" class=\"sponsor-logo-img\" loading=\"lazy\">";
    }
    $nombre = e($patrocinador['nombre'] ?? '');
    return "<span class=\"sponsor-wordmark\">{$nombre}</span>";
}

/**
 * Tarjeta de un encuentro para las listas del panel admin (fase de grupos y playoffs comparten el mismo diseño).
 * Requiere sesión con csrf_token() disponible.
 */
/**
 * Tarjeta de un encuentro en el panel.
 *
 * $destacado marca el encuentro al que hay que volver después de trabajar su ficha: la
 * tarjeta lleva un realce y el navegador baja sola hasta ella (ver data-ir-a en la vista).
 * Sin esto, guardar un evento devolvía al organizador al principio de una lista de 120
 * encuentros y había que buscar el partido a mano cada vez.
 */
function admin_tarjeta_partido(array $p, array $equiposPorId, bool $destacado = false): string
{
    $local = $equiposPorId[$p['equipo_local']] ?? null;
    $visit = $equiposPorId[$p['equipo_visitante']] ?? null;
    if (!$local || !$visit) {
        return '';
    }

    // Textos según el deporte de la copa activa: en basketball se habla de puntos y
    // faltas, no de goles y tarjetas (mismo criterio que la ficha de eventos).
    $deporteCopa = copa_actual()['deporte'] ?? null;
    $txtAnotaciones = mb_strtolower(etiqueta_anotaciones($deporteCopa));
    $txtFaltas = mb_strtolower(etiqueta_faltas_leves($deporteCopa));

    $jugado = $p['estado'] === 'jugado';
    // Nombre propio del encuentro en fases finales ("Partido A (5.º vs 8.º)").
    $nombreFase = partido_nombre_fase($p);
    $etiquetaFase = $nombreFase !== '' ? '<span class="partido-etiqueta d-block mb-1"><i class="bi bi-trophy me-1"></i>' . e($nombreFase) . '</span>' : '';
    $fecha = e(formatear_fecha_larga($p['fecha']));
    $hora = e($p['hora']);
    $cancha = e($p['cancha']);
    $logoLocal = logo_equipo($local, 40);
    $logoVisit = logo_equipo($visit, 40);
    $nombreLocal = e($local['nombre']);
    $nombreVisit = e($visit['nombre']);
    $badgeEstado = $jugado
        ? '<span class="badge badge-estado-jugado rounded-pill px-2 py-1 small">Jugado</span>'
        : '<span class="badge badge-estado-programado rounded-pill px-2 py-1 small">Programado</span>';
    $botonEditar = $jugado
        ? '<i class="bi bi-pencil"></i>'
        : '<i class="bi bi-clipboard-check"></i> Capturar';
    $urlEditar = e(url('admin/partidos.php?accion=editar&id=' . $p['id']));
    $csrf = e(csrf_token());
    $id = (int) $p['id'];

    // Se ofrece desde que se crea el partido (no solo cuando ya está "jugado"): el
    // árbitro/admin suele ir llenando la ficha -goles, tarjetas, cambios- a medida que
    // ocurren, no solo después de capturar el marcador final.
    $urlEventos = e(url('admin/partido_eventos.php?partido_id=' . $id));
    $tituloEventos = e(ucfirst($txtAnotaciones) . ', ' . $txtFaltas . ' y cambios');
    $botonEventos = "<a href=\"{$urlEventos}\" class=\"btn btn-sm btn-outline-secondary\" title=\"{$tituloEventos}\"><i class=\"bi bi-clipboard-data\"></i> Eventos</a>";

    // Enlace público de transmisión en vivo: se puede abrir en una pantalla/TV para la
    // afición (marcador grande y feed de eventos que se refresca solo) o copiar y compartir.
    // El enlace que se COPIA debe ser ABSOLUTO (con https://dominio): antes se copiaba la
    // ruta relativa (/copa/partido_vivo.php?id=N) y al pegarla en WhatsApp no era un link
    // válido — quien lo recibía no podía abrir nada.
    $urlVivo = e(SITE_ORIGIN . url_copa('partido_vivo.php?id=' . $id));
    $botonVivo = "<a href=\"{$urlVivo}\" target=\"_blank\" class=\"btn btn-sm btn-outline-secondary\" title=\"Abrir transmisión en vivo\"><i class=\"bi bi-broadcast\"></i></a>";
    $botonCopiarVivo = "<button type=\"button\" class=\"btn btn-sm btn-outline-secondary btn-copiar-url\" data-url=\"{$urlVivo}\" title=\"Copiar enlace de transmisión en vivo\"><i class=\"bi bi-link-45deg\"></i></button>";

    $botonDescargar = '';
    $botonImagen = '';
    if ($jugado) {
        $urlDescargar = e(url_copa('partido.php?id=' . $id . '&imprimir=1'));
        $botonDescargar = "<a href=\"{$urlDescargar}\" target=\"_blank\" class=\"btn btn-sm btn-outline-secondary\" title=\"Descargar ficha en PDF\"><i class=\"bi bi-download\"></i></a>";
        // Imagen del marcador lista para Instagram/WhatsApp (ver partido_imagen.php)
        $urlImagen = e(url_copa('partido_imagen.php?id=' . $id));
        $botonImagen = "<a href=\"{$urlImagen}\" target=\"_blank\" class=\"btn btn-sm btn-outline-secondary\" title=\"Imagen del resultado para compartir\"><i class=\"bi bi-image\"></i></a>";
    }

    // Interruptor rápido para marcar jugado/programado sin abrir el formulario completo
    // (útil a mitad de temporada, cuando hay que ir capturando encuentros seguidos). Lleva
    // texto visible ("Jugado") porque un switch sin etiqueta no comunica qué hace.
    $toggleChecked = $jugado ? 'checked' : '';
    // Desmarcar un encuentro ya jugado es REABRIR un resultado en firme (sale de la tabla
    // de posiciones hasta volver a marcarlo): lleva confirmación explícita y va a bitácora.
    $confirmarReapertura = $jugado
        ? ' data-confirm="Este resultado ya está en firme. ¿Reabrirlo para corrección? Saldrá de la tabla de posiciones hasta que lo marques como jugado de nuevo, y quedará registrado en la bitácora."'
        : '';
    $toggleJugado = <<<HTML
<form method="post" class="d-flex align-items-center gap-1 mb-0" title="Marcar como jugado"{$confirmarReapertura}>
    <input type="hidden" name="csrf_token" value="{$csrf}">
    <input type="hidden" name="accion" value="alternar_jugado">
    <input type="hidden" name="id" value="{$id}">
    <input class="form-check-input m-0" type="checkbox" role="switch" id="switchJugado{$id}" style="cursor:pointer;" data-envia-al-cambiar {$toggleChecked}>
    <label class="form-check-label small text-muted mb-0" for="switchJugado{$id}" style="cursor:pointer;">Jugado</label>
</form>
HTML;

    // Marcador de solo lectura: ya no se captura a mano aquí. El resultado se calcula
    // automáticamente desde los goles registrados en la ficha de "Eventos" (botón abajo),
    // así que aquí solo se muestra. Un guion cuando todavía no hay goles / no está jugado.
    $valorLocal = $p['marcador_local'] !== null ? (int) $p['marcador_local'] : '–';
    $valorVisit = $p['marcador_visitante'] !== null ? (int) $p['marcador_visitante'] : '–';
    // flex-nowrap: la regla de móvil que deja envolver los d-flex de las tarjetas (para
    // que los BOTONES bajen de línea) alcanzaba también esta fila y la del marcador, y un
    // equipo terminaba dibujado DEBAJO del otro. Estas dos filas jamás deben partirse.
    // Voleibol: el detalle de los sets va debajo del marcador ("25-20 · 22-25").
    $setsHtml = ($p['sets'] ?? '') !== '' ? '<div class="small text-muted text-center">' . e(voleibol_texto_sets($p)) . '</div>' : '';
    // Fase final empatada y definida por penales: "(4-3 pen.)" debajo del marcador.
    if (partido_texto_penales($p) !== '') {
        $setsHtml .= '<div class="small fw-semibold text-center">' . e(partido_texto_penales($p)) . '</div>';
    }
    $marcadorDisplay = <<<HTML
<div class="d-flex flex-column align-items-center">
<div class="d-flex flex-nowrap align-items-center gap-2" title="El marcador se calcula desde los {$txtAnotaciones} registrados en Eventos">
    <span class="fs-3 fw-bold" style="min-width:34px;text-align:center;">{$valorLocal}</span>
    <span class="text-muted">-</span>
    <span class="fs-3 fw-bold" style="min-width:34px;text-align:center;">{$valorVisit}</span>
</div>
{$setsHtml}
</div>
HTML;

    $claseDestacada = $destacado ? ' partido-destacado' : '';

    return <<<HTML
<div class="col" id="partido-{$id}">
    <div class="card-suave p-3{$claseDestacada}">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small text-muted">{$etiquetaFase}{$fecha} · {$hora}</span>
            <div class="d-flex align-items-center gap-2">
                {$toggleJugado}
                {$badgeEstado}
            </div>
        </div>
        <div class="d-flex flex-nowrap align-items-center justify-content-between mb-2">
            <div class="equipo-col">{$logoLocal}<span class="nombre">{$nombreLocal}</span></div>
            {$marcadorDisplay}
            <div class="equipo-col">{$logoVisit}<span class="nombre">{$nombreVisit}</span></div>
        </div>
        <div class="d-flex justify-content-between align-items-center">
            <span class="small text-muted"><i class="bi bi-geo-alt me-1"></i>{$cancha}</span>
            <div class="d-flex gap-1">
                {$botonEventos}
                {$botonVivo}
                {$botonCopiarVivo}
                {$botonDescargar}
                {$botonImagen}
                <a href="{$urlEditar}" class="btn btn-sm btn-outline-secondary">{$botonEditar}</a>
                <form method="post" data-confirm="¿Eliminar este encuentro?">
                    <input type="hidden" name="csrf_token" value="{$csrf}">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="{$id}">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
            </div>
        </div>
    </div>
</div>
HTML;
}

function formatear_fecha_larga(string $fecha): string
{
    $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    $ts = strtotime($fecha);
    if ($ts === false) {
        return e($fecha);
    }
    $dia = $dias[(int) date('w', $ts)];
    $numero = date('d', $ts);
    $mes = $meses[(int) date('n', $ts)];
    return "{$dia} {$numero} {$mes}";
}

function formatear_fecha_corta(string $fecha): string
{
    $ts = strtotime($fecha);
    if ($ts === false) {
        return e($fecha);
    }
    $meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    return date('d', $ts) . ' ' . $meses[(int) date('n', $ts)];
}

function nivel_patrocinio_label(string $nivel): string
{
    return match ($nivel) {
        'oficial' => 'Patrocinador Oficial',
        'oro' => 'Patrocinador Oro',
        'plata' => 'Patrocinador Plata',
        default => ucfirst($nivel),
    };
}

function icono_balon(int $size = 24): string
{
    return <<<SVG
<svg width="{$size}" height="{$size}" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
    <circle cx="12" cy="12" r="10.5" stroke="currentColor" stroke-width="1.6"/>
    <path d="M2 12h20M12 1.5v21M4.5 4.5c3 3 3 12 0 15M19.5 4.5c-3 3-3 12 0 15" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
</svg>
SVG;
}

function icono_futbol(int $size = 24): string
{
    return <<<SVG
<svg width="{$size}" height="{$size}" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
    <circle cx="12" cy="12" r="10.5" stroke="currentColor" stroke-width="1.6"/>
    <path d="M12 7.2l4.2 3-1.6 4.9h-5.2l-1.6-4.9z" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/>
    <path d="M12 7.2V2.3M16.2 10.2l4.4-1.4M14.8 15.1l2.7 3.9M9.2 15.1l-2.7 3.9M7.8 10.2l-4.4-1.4" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/>
</svg>
SVG;
}

function icono_voleibol(int $size = 24): string
{
    return <<<SVG
<svg width="{$size}" height="{$size}" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
    <circle cx="12" cy="12" r="10.5" stroke="currentColor" stroke-width="1.6"/>
    <path d="M12 1.5c-1.8 3.5-1.8 7.5 0 10.5M12 12c3.5.2 7-1.5 9.4-4.6M12 12c-1.7 3-5 5.4-9 5.6M6.8 3.4c3.4 1.4 5.2 4.9 5.2 8.6M20.6 16.2c-3.4.9-7.1-.4-8.6-4.2M8 21.6c.6-3.6 2.4-6.8 4-9.6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/>
</svg>
SVG;
}

/**
 * Logo oficial de la plataforma (círculo con los 4 balones), usado en navbar, footer,
 * login y registro cuando no hay una copa concreta detrás — no tendría sentido mostrar
 * un balón de basketball como si fuera el ícono genérico del sitio.
 */
function icono_multideporte(int $size = 24): string
{
    // asset_url() le pone ?v=<fecha del archivo>: al cambiar el logo cambia la URL y el
    // navegador ya no puede seguir mostrando el viejo que tenía guardado en caché.
    $src = e(asset_url('assets/img/logo.png'));
    return "<img src=\"{$src}\" width=\"{$size}\" height=\"{$size}\" style=\"border-radius:50%;object-fit:cover;display:block;\" alt=\"\">";
}

/**
 * Balón REAL del deporte (las fotos PNG de assets/img) como icono inline. Es el toque
 * visual característico de la app: donde un sitio genérico pondría un punto o un emoji,
 * aquí aparece el balón del deporte de la copa (basketball naranja o fútbol clásico).
 */
function icono_balon_img(?string $deporte, int $size = 20, string $clase = ''): string
{
    $archivo = DEPORTES[$deporte ?? '']['balon'] ?? 'balon-basketball.png';
    $src = e(url('assets/img/' . $archivo));
    return "<img src=\"{$src}\" width=\"{$size}\" height=\"{$size}\" class=\"{$clase}\" style=\"object-fit:contain;vertical-align:-0.18em;\" alt=\"\">";
}

/**
 * Icono según el deporte de la copa, para que basketball y fútbol se vean distintos
 * en el navbar, footer y panel admin (no solo en el nombre). Sin deporte (contexto
 * genérico, sin copa activa) usa el ícono multideporte en vez de asumir basketball.
 */
function icono_deporte(?string $deporte, int $size = 24): string
{
    if ($deporte === null) {
        return icono_multideporte($size);
    }
    return match ($deporte) {
        'futbol' => icono_futbol($size),
        'voleibol' => icono_voleibol($size),
        default => icono_balon($size),
    };
}

/**
 * Identidad visual de la copa/liga: SU logo si el organizador subió uno, y solo si no,
 * el balón/ícono genérico del deporte. Es lo que se pinta en el navbar, el footer, el
 * sidebar del panel y el hero — la marca del torneo manda sobre el ícono por defecto.
 *
 * $torneo puede ser null (portada, login, listado): ahí va el logo de la plataforma.
 */
function logo_torneo(?array $torneo, int $size = 42, string $clase = ''): string
{
    if ($torneo === null) {
        return icono_multideporte($size);
    }
    if (!empty($torneo['logo'])) {
        $src = e(url_imagen((string) $torneo['logo']));
        $alt = e($torneo['nombre'] ?? '');
        return "<img src=\"{$src}\" alt=\"{$alt}\" width=\"{$size}\" height=\"{$size}\" class=\"logo-torneo {$clase}\" style=\"object-fit:contain;border-radius:50%;background:rgba(255,255,255,.92);padding:3px;display:block;\">";
    }
    // Sin logo propio: el ícono del deporte dentro de la píldora degradada de siempre.
    $iconoSize = max(14, (int) round($size * 0.52));
    return '<span class="badge-pill-icon ' . e($clase) . '" style="width:' . $size . 'px;height:' . $size . 'px;">' . icono_deporte($torneo['deporte'] ?? null, $iconoSize) . '</span>';
}

/**
 * Etiquetas del <head> para el ícono del sitio y "Agregar a la pantalla de inicio".
 *
 * Dentro de una copa: el ícono es el ESCUDO de la copa y el nombre de la app es el de la
 * copa (ver Controllers/Publico/AppIcono.php). Fuera de una copa (portada, login, panel):
 * el logo de la plataforma. iPhone usa apple-touch-icon; Android, el manifest.
 */
function etiquetas_icono_app(?array $torneo = null): string
{
    $html = '<link rel="icon" href="' . e(asset_url('assets/img/app/favicon-32.png')) . '" type="image/png" sizes="32x32">' . "\n";
    if ($torneo !== null && !empty($torneo['slug'])) {
        $v = rawurlencode((string) ($torneo['logo'] ?? '0'));
        // Siempre con el slug explícito (también en la copa predeterminada): las rutas de
        // copa pedidas sin slug mandan a la portada.
        $base = url($torneo['slug'] . '/');
        $html .= '    <link rel="apple-touch-icon" sizes="180x180" href="' . e($base . 'icono.php?t=180&v=' . $v) . '">' . "\n"
            . '    <link rel="manifest" href="' . e($base . 'manifest.php') . '">' . "\n"
            . '    <meta name="apple-mobile-web-app-title" content="' . e(mb_substr((string) $torneo['nombre'], 0, 30)) . '">' . "\n";
    } else {
        $html .= '    <link rel="apple-touch-icon" sizes="180x180" href="' . e(asset_url('assets/img/app/apple-touch-icon.png')) . '">' . "\n"
            . '    <link rel="manifest" href="' . e(asset_url('manifest.webmanifest')) . '">' . "\n"
            . '    <meta name="apple-mobile-web-app-title" content="' . e(NOMBRE_PLATAFORMA) . '">' . "\n";
    }
    return $html . '    <meta name="mobile-web-app-capable" content="yes">' . "\n"
        . '    <meta name="apple-mobile-web-app-capable" content="yes">';
}

/**
 * Escudo de la copa para el encabezado de las hojas impresas (reportes, nómina,
 * calendario, ficha del partido...). Solo el logo que subió el organizador: si no subió
 * ninguno no se pinta nada (un balón genérico en un documento oficial se ve de relleno).
 */
function escudo_reporte(?array $torneo, int $size = 64): string
{
    if ($torneo === null || empty($torneo['logo'])) {
        return '';
    }
    return '<img src="' . e(url_imagen((string) $torneo['logo'])) . '" alt="' . e($torneo['nombre'] ?? '') . '"'
        . ' width="' . $size . '" height="' . $size . '" class="ficha-escudo">';
}

/**
 * Nombre del deporte para usar en párrafos genéricos (patrocinadores, etc.) que antes
 * asumían "basketball femenino" sin importar la copa/liga real. Cada deporte nuevo que
 * se agregue al catálogo (ver admin/torneos.php) debe sumarse aquí también.
 */
function nombre_deporte(?string $deporte): string
{
    return DEPORTES[$deporte ?? '']['nombre_minuscula'] ?? 'basketball';
}

/**
 * Forma masculina o femenina de una palabra ("Entrenador"/"Entrenadora",
 * "Jugador"/"Jugadora"...) según torneos.genero. "Mixto" o sin configurar usa la forma
 * masculina, que es la que ya usaba el sitio como genérica antes de tener este campo.
 */
function forma_genero(?string $genero, string $masculino, string $femenino): string
{
    return $genero === 'femenino' ? $femenino : $masculino;
}

/**
 * Sufijo para frases tipo "el fútbol{sufijo}" / "el basketball{sufijo}" (categoría del
 * deporte, no la persona: siempre "femenino"/"masculino", nunca "femenina"/"masculina").
 * Vacío en modo mixto para no forzar una categoría que la copa no declaró.
 */
function sufijo_genero_deporte(?string $genero): string
{
    return match ($genero) {
        'femenino' => ' femenino',
        'masculino' => ' masculino',
        default => '',
    };
}

/**
 * Oscurece un color hex (#rrggbb) un porcentaje dado, para derivar variantes
 * "oscuras" de los colores que el admin elige por copa (ej. hover de botones).
 */
function color_oscurecer(string $hex, float $factor): string
{
    if (!preg_match('/^#?([0-9a-fA-F]{6})$/', $hex, $m)) {
        return '#000000';
    }
    $valor = $m[1];
    $r = (int) max(0, min(255, hexdec(substr($valor, 0, 2)) * (1 - $factor)));
    $g = (int) max(0, min(255, hexdec(substr($valor, 2, 2)) * (1 - $factor)));
    $b = (int) max(0, min(255, hexdec(substr($valor, 4, 2)) * (1 - $factor)));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

function color_hex_valido(?string $hex, string $porDefecto): string
{
    if (is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
        return $hex;
    }
    return $porDefecto;
}

/**
 * Genera las variables CSS (--color-primario, etc.) para que cada copa se vea con
 * SUS propios colores en vez del morado/rosa fijo de Copa Estrellas. El acento rosa
 * de la marca (--color-rosa) solo se mantiene para la copa predeterminada (Copa
 * Estrellas); el resto usa su propio color de acento, así el panel admin y el sitio
 * público de las demás copas se ven neutros según lo que el organizador eligió.
 */
function color_hex_a_rgb(string $hex): string
{
    if (!preg_match('/^#?([0-9a-fA-F]{6})$/', $hex, $m)) {
        return '0,0,0';
    }
    $valor = $m[1];
    return hexdec(substr($valor, 0, 2)) . ',' . hexdec(substr($valor, 2, 2)) . ',' . hexdec(substr($valor, 4, 2));
}

/**
 * Ya no existe ninguna copa "predeterminada" (ese concepto se quitó), así que el acento
 * rosa fijo de marca tampoco aplica a nadie: cada copa (o el contexto genérico sin copa)
 * usa su propio acento como "rosa" también, para que degradados/sombras que dependan de
 * --color-rosa se vean coherentes con los colores que el organizador eligió.
 */
function torneo_variables_css(?array $torneo): string
{
    // Contexto genérico (portada, login, listado de copas — sin copa activa): usa la
    // paleta VIBRANTE de ControlDep (rojo-naranja -> oro, sobre azul marino), no grises neutros. Los
    // grises pizarra que había antes apagaban toda la primera impresión del sitio:
    // botones, círculos de pasos y acentos se veían desteñidos. Cada copa sigue
    // pintándose con SUS propios colores cuando está activa.
    $primario = color_hex_valido($torneo['color_primario'] ?? null, '#e8410c');
    $secundario = color_hex_valido($torneo['color_secundario'] ?? null, '#ffb300');
    $acento = color_hex_valido($torneo['color_acento'] ?? null, '#ff7a00');
    $oscuro = color_oscurecer($primario, 0.35);

    $variables = [
        'color-primario' => $primario,
        'color-primario-oscuro' => $oscuro,
        'color-secundario' => $secundario,
        'color-acento' => $acento,
        'color-rosa' => $acento,
    ];

    $css = '';
    foreach ($variables as $nombre => $valor) {
        $css .= "--{$nombre}:" . e($valor) . ';';
        $css .= "--{$nombre}-rgb:" . color_hex_a_rgb($valor) . ';';
    }

    return "<style>:root{{$css}}</style>";
}

function redirigir_con_mensaje(string $ruta, string $tipo, string $mensaje): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
    header('Location: ' . $ruta);
    exit;
}

function obtener_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Par de colores para un equipo, repartidos por el círculo cromático.
 *
 * No son aleatorios de verdad a propósito: con azar puro, en una liga de 16 equipos
 * salen dos o tres casi del mismo color y en la tabla no se distinguen. Se reparten los
 * tonos con el ángulo áureo (137.5°), que va llenando el círculo dejando la mayor
 * separación posible entre uno y el siguiente, sin importar cuántos sean.
 *
 * La saturación y la luminosidad se dejan fijas en un rango que se ve bien sobre fondo
 * claro y sobre fondo oscuro, para que el escudo automático sea legible en los dos.
 *
 * @param int $indice Posición del equipo en la tanda (0, 1, 2...).
 * @return array{primario: string, secundario: string}
 */
function colores_para_equipo(int $indice): array
{
    $tono = fmod($indice * 137.508, 360.0);

    // Con 16 equipos el ángulo áureo deja dos tonos a solo 12° de distancia, que a simple
    // vista se parecen. Por eso además se alterna la luminosidad en un ciclo de tres: los
    // pares que quedan cerca de tono terminan cayendo en luminosidades distintas, así que
    // igual se diferencian. Es más barato que buscar el reparto perfecto.
    $luminosidad = [0.46, 0.36, 0.56][$indice % 3];

    return [
        'primario' => color_hsl_a_hex($tono, 0.62, $luminosidad),
        // El secundario va a 35° del primario: se nota distinto sin pelearse con él.
        'secundario' => color_hsl_a_hex(fmod($tono + 35.0, 360.0), 0.70, min(0.68, $luminosidad + 0.14)),
    ];
}

function color_hsl_a_hex(float $h, float $s, float $l): string
{
    $c = (1 - abs(2 * $l - 1)) * $s;
    $x = $c * (1 - abs(fmod($h / 60.0, 2.0) - 1));
    $m = $l - $c / 2;

    [$r, $g, $b] = match (true) {
        $h < 60 => [$c, $x, 0.0],
        $h < 120 => [$x, $c, 0.0],
        $h < 180 => [0.0, $c, $x],
        $h < 240 => [0.0, $x, $c],
        $h < 300 => [$x, 0.0, $c],
        default => [$c, 0.0, $x],
    };

    return sprintf('#%02x%02x%02x',
        (int) round(($r + $m) * 255),
        (int) round(($g + $m) * 255),
        (int) round(($b + $m) * 255)
    );
}

/**
 * Enlace de WhatsApp a partir de lo que el organizador haya escrito.
 *
 * Se acepta tanto un número suelto ("5512 3456", "502 5512 3456") como un enlace ya armado
 * de wa.me o de chat.whatsapp.com (los grupos), porque cada quien copia lo que tiene a
 * mano. Un número de 8 dígitos se asume de Guatemala y se le antepone el 502: es el caso
 * normal aquí y ahorra explicar qué es un código de país.
 *
 * Devuelve la URL SIN escapar: quien la imprima tiene que pasarla por e(). Se hace así
 * para no mezclar con url_externa_segura(), que sí devuelve escapado.
 *
 * @return string Vacío si no hay nada usable.
 */
function url_whatsapp(?string $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '') {
        return '';
    }

    // Un enlace de invitación a grupo o un wa.me ya armado se respeta tal cual.
    if (preg_match('#^https?://#i', $valor)) {
        return $valor;
    }

    $digitos = preg_replace('/\D/', '', $valor);
    if ($digitos === '' || mb_strlen($digitos) < 8) {
        return '';
    }
    if (mb_strlen($digitos) === 8) {
        $digitos = '502' . $digitos;
    }

    return 'https://wa.me/' . $digitos;
}

/**
 * Redes de la copa que tienen algo cargado, listas para pintar en el pie del sitio.
 *
 * @return array<int, array{url:string, icono:string, texto:string}>
 */
function redes_del_torneo(array $torneo): array
{
    $redes = [];
    foreach ([
        ['clave' => 'instagram', 'icono' => 'bi-instagram', 'texto' => 'Instagram'],
        ['clave' => 'facebook', 'icono' => 'bi-facebook', 'texto' => 'Facebook'],
        ['clave' => 'tiktok', 'icono' => 'bi-tiktok', 'texto' => 'TikTok'],
    ] as $red) {
        $valor = trim((string) ($torneo[$red['clave']] ?? ''));
        if ($valor === '') {
            continue;
        }
        // url_externa_segura() devuelve '#' cuando el enlace no es http(s) — por ejemplo
        // un javascript: — y ya viene escapado.
        $url = url_externa_segura($valor);
        if ($url === '#') {
            continue;
        }
        $redes[] = ['url' => $url, 'icono' => $red['icono'], 'texto' => $red['texto']];
    }

    $wa = url_whatsapp($torneo['whatsapp'] ?? null);
    if ($wa !== '') {
        // url_whatsapp() devuelve la URL cruda, así que aquí se escapa para dejar toda la
        // lista en el mismo estado: lista para imprimir sin volver a escapar.
        $redes[] = ['url' => url_externa_segura($wa), 'icono' => 'bi-whatsapp', 'texto' => 'WhatsApp'];
    }

    return $redes;
}

/**
 * Botón "X" para quitar un archivo ya subido, con su campo oculto y el enlace de deshacer.
 *
 * Va DENTRO de la miniatura (.vista-previa-item), encima de la imagen. Sustituye a la
 * casilla de "quitar la actual": ver la imagen con su X es más directo que leer una
 * casilla, y no deja dudas de cuál se está quitando.
 *
 * No borra nada al momento: pone el campo oculto en 1 y tacha la miniatura. El borrado
 * real lo hace resolver_archivo_guardado() al guardar el formulario, así que un clic de
 * más se deshace sin haber perdido nada.
 *
 * @param string $campo Nombre del campo POST (quitar_logo, quitar_foto...).
 * @param string $queCosa Cómo se le llama en el diálogo ("el escudo", "la foto"...).
 * @param string $nota Qué pasa al quitarlo, para que nadie borre a ciegas.
 */
function boton_quitar_archivo(string $campo, string $queCosa, string $nota = ''): string
{
    $id = 'campo_' . preg_replace('/[^a-z0-9_]/i', '', $campo);

    return '<input type="hidden" name="' . e($campo) . '" id="' . e($id) . '" value="0">'
        . '<button type="button" class="btn-quitar-archivo" data-campo="' . e($id) . '"'
        . ' data-nombre="' . e($queCosa) . '" data-nota="' . e($nota) . '"'
        . ' aria-pressed="false" aria-label="Quitar ' . e($queCosa) . '" title="Quitar ' . e($queCosa) . '">'
        . '<i class="bi bi-x-lg"></i></button>';
}

/**
 * Enlace de deshacer que acompaña al botón de quitar. Va fuera de la miniatura, como
 * hermano suyo dentro del contenedor de vista previa.
 */
function enlace_deshacer_quitar(): string
{
    return '<button type="button" class="deshacer-quitar btn btn-link btn-sm p-0 d-none">'
        . '<i class="bi bi-arrow-counterclockwise me-1"></i>Deshacer, no quitarla</button>';
}
