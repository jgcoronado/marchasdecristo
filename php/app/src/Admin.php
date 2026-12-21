<?php

declare(strict_types=1);

namespace App;

/**
 * Controladores del panel de administración (server-rendered).
 * Ports de app/login, app/dashboard/* y app/api/admin/* (formularios + PRG + CSRF).
 */
final class Admin
{
    private static function nowMs(): int
    {
        return (int) round(microtime(true) * 1000);
    }

    /** ¿Cambió el valor (con normalización, ignorando tipo)? */
    private static function changed(mixed $a, mixed $b): bool
    {
        $an = AdminRepo::normalize($a);
        $bn = AdminRepo::normalize($b);
        return ((string) ($an ?? "\x00")) !== ((string) ($bn ?? "\x00"));
    }

    /** @return list<int> IDs de autor enviados (dedup, positivos, ordenados). */
    private static function postAutoresIds(): array
    {
        $raw = $_POST['autoresIds'] ?? [];
        if (!is_array($raw)) $raw = [$raw];
        $ids = array_values(array_unique(array_filter(
            array_map(static fn($v): int => (int) $v, $raw),
            static fn(int $n): bool => $n > 0
        )));
        sort($ids);
        return $ids;
    }

    private static function noticeFromQuery(): ?array
    {
        if (isset($_GET['saved'])) return ['type' => 'ok', 'msg' => 'Cambios guardados.'];
        if (isset($_GET['created'])) return ['type' => 'ok', 'msg' => 'Creado correctamente.'];
        if (isset($_GET['diaExtra'])) return ['type' => 'ok', 'msg' => 'La hermandad ya existía en otro día: ahora sale también en este, sin duplicarla.'];
        if (isset($_GET['creados'])) {
            $creados = (int) $_GET['creados'];
            $existentes = (int) ($_GET['existentes'] ?? 0);
            $msg = $creados === 1 ? '1 acompañamiento creado.' : "$creados acompañamientos creados.";
            if ($existentes > 0) $msg .= $existentes === 1 ? ' 1 año ya existía (sin duplicar).' : " $existentes años ya existían (sin duplicar).";
            // Alta desde la ficha de banda: lo que se creó de paso en la nómina de Semana Santa.
            if (is_string($_GET['nomina'] ?? null) && $_GET['nomina'] !== '') $msg .= ' Añadido a Semana Santa: ' . $_GET['nomina'] . '.';
            return ['type' => 'ok', 'msg' => $msg];
        }
        if (isset($_GET['importados'])) {
            $n = (int) $_GET['importados'];
            $ya = (int) ($_GET['yaEstaban'] ?? 0);
            $msg = ($n === 1 ? '1 acompañamiento importado' : "$n acompañamientos importados") . ' de ' . (int) ($_GET['desde'] ?? 0) . '.';
            if ($ya > 0) $msg .= $ya === 1 ? ' 1 ya estaba en ese año (sin duplicar).' : " $ya ya estaban en ese año (sin duplicar).";
            return ['type' => 'ok', 'msg' => $msg];
        }
        if (isset($_GET['editado'])) {
            $msg = 'Acompañamiento actualizado.';
            if (is_string($_GET['nomina'] ?? null) && $_GET['nomina'] !== '') $msg .= ' Añadido a Semana Santa: ' . $_GET['nomina'] . '.';
            return ['type' => 'ok', 'msg' => $msg];
        }
        if (isset($_GET['borrados'])) {
            $borrados = (int) $_GET['borrados'];
            return ['type' => 'ok', 'msg' => $borrados === 1 ? '1 acompañamiento eliminado.' : "$borrados acompañamientos eliminados."];
        }
        if (isset($_GET['anios'])) {
            $partes = [];
            if ((int) ($_GET['aC'] ?? 0) > 0) $partes[] = (int) $_GET['aC'] . ' año(s) añadido(s)';
            if ((int) ($_GET['aF'] ?? 0) > 0) $partes[] = (int) $_GET['aF'] . ' año(s) fusionado(s) con otra línea de la misma banda y paso';
            if ((int) ($_GET['aB'] ?? 0) > 0) $partes[] = (int) $_GET['aB'] . ' año(s) eliminado(s)';
            return ['type' => 'ok', 'msg' => 'Años actualizados' . ($partes ? ': ' . implode(', ', $partes) : '') . '.'];
        }
        if (isset($_GET['movidos'])) {
            $movidos = (int) $_GET['movidos'];
            return ['type' => 'ok', 'msg' => $movidos === 1 ? '1 acompañamiento movido de paso.' : "$movidos acompañamientos movidos de paso."];
        }
        if (isset($_GET['convertido'])) {
            $n = (int) $_GET['convertido'];
            return ['type' => 'ok', 'msg' => $n === 1 ? '1 contrato creado a partir de la pendiente.' : "$n contratos creados a partir de la pendiente."];
        }
        if (isset($_GET['deleted'])) return ['type' => 'ok', 'msg' => 'Relación eliminada.'];
        if (isset($_GET['etapaBorrada'])) return ['type' => 'ok', 'msg' => 'Etapa eliminada.'];
        if (isset($_GET['moved'])) return ['type' => 'ok', 'msg' => 'Variante reasignada.'];
        if (isset($_GET['split'])) return ['type' => 'ok', 'msg' => 'Variante separada en una nueva dedicatoria.'];
        if (isset($_GET['unified'])) return ['type' => 'ok', 'msg' => 'Variantes unificadas · ' . (int) $_GET['unified'] . ' marchas reescritas.'];
        if (isset($_GET['propuesta'])) return ['type' => 'ok', 'msg' => 'Propuesta enviada. El administrador la revisará antes de aplicarla.'];
        if (isset($_GET['aplicada'])) return ['type' => 'ok', 'msg' => 'Propuesta aceptada y aplicada a la base de datos.'];
        if (isset($_GET['rechazada'])) return ['type' => 'info', 'msg' => 'Propuesta rechazada.'];
        if (isset($_GET['nochanges'])) return ['type' => 'info', 'msg' => 'No había cambios que guardar.'];
        if (isset($_GET['social'])) return ['type' => 'ok', 'msg' => 'Enlaces sociales actualizados.'];
        if (isset($_GET['resuelto'])) return ['type' => 'ok', 'msg' => 'Duda resuelta.'];
        if (isset($_GET['descartado'])) return ['type' => 'info', 'msg' => 'Duda descartada.'];
        if (isset($_GET['err'])) {
            $code = (string) preg_replace('/[^A-Z_]/', '', (string) $_GET['err']);
            return ['type' => 'error', 'msg' => self::ERRORES_PROPUESTA[$code] ?? 'Error: ' . $code];
        }
        return null;
    }

    /** Mensajes legibles de los códigos que añade el circuito de propuestas. */
    private const ERRORES_PROPUESTA = [
        'CONFLICTO_SIN_CONFIRMAR' => 'Hay campos que cambiaron después de la propuesta: revísalos y marca la casilla de confirmación antes de aceptar.',
        'CAMBIADO_DESDE_PROPUESTA' => 'Los acompañamientos sobre los que actúa la propuesta han cambiado desde que se hizo (años fundidos, banda, paso o tramo distintos). No se ha aplicado: recházala y que se vuelva a proponer sobre lo que hay ahora.',
        'DEPENDE_DE_PENDIENTE' => 'Esta propuesta cuelga de otra que aún está pendiente: acepta primero aquella.',
        'DEPENDENCIA_NO_APLICADA' => 'Esta propuesta cuelga de otra que se rechazó o no se encuentra: no se puede aplicar.',
        'CUPO_PROPUESTAS' => 'Tienes demasiadas propuestas sin revisar. Espera a que el administrador revise las pendientes.',
        'PROPUESTA_DEMASIADO_GRANDE' => 'La propuesta es demasiado grande para enviarla de una vez.',
        'CERROJO_NO_DISPONIBLE' => 'No se pudo bloquear el almacén de propuestas; vuelve a intentarlo.',
        'SELECCION_VACIA' => 'No hay acompañamientos seleccionados (o ya no existen): no se ha enviado nada.',
        'PASO_REQUERIDO' => 'Elige el paso de la nómina de Semana Santa: el alta con hermandad en texto libre es solo del administrador.',
        'DEPENDENCIA_INVALIDA' => 'La propuesta de la que querías colgar esta ya no está pendiente o no es tuya.',
        'PASO_DE_VIRGEN' => 'Los acompañamientos de paso de Virgen (o de palio) no se registran: solo pasos de Cristo.',
        'TRAMO_SIN_PASO' => 'Para indicar ida o vuelta hay que elegir el paso.',
        'INVALID_TRAMO' => 'El tramo solo puede ser ida o vuelta.',
        'INVALID_RANGO' => 'Revisa los años: el de fin no puede ser anterior al de inicio, ni el rango de más de 100 años.',
        'INVALID_BANDA' => 'Elige una banda de la lista.',
        'DIA_REQUERIDO' => 'La hermandad no está en la Semana Santa de esta localidad: indica también su día.',
        'HERMANDAD_REQUERIDA' => 'Indica la hermandad.',
        'DIA_DISTINTO_DE_HERMANDAD' => 'Esa hermandad sale otro día: déjalo vacío o elige uno de los suyos (el cambio de día se hace en Semana Santa).',
        'PROVINCIA_DISTINTA' => 'Esa localidad ya está registrada en otra provincia.',
        'INVALID_LOCALIDAD' => 'Esa localidad no está en el catálogo de municipios de la provincia elegida.',
        'PASO_DUPLICADO' => 'Esa hermandad ya tiene un paso con ese nombre ese mismo día. El mismo paso sí puede estar en otro de sus días.',
        'YA_TIENE_CRUZ_GUIA' => 'Esa hermandad ya tiene cruz de guía ese mismo día.',
        'POSIBLE_DUPLICADO' => 'No se ha creado la marcha: se parece a otra que ya existe (mismo autor o misma banda de estreno). Si es la misma, usa «Asociar a marcha existente»; si de verdad es otra, marca la casilla de confirmación antes de aceptar.',
    ];

    private static function isAdmin(array $session): bool
    {
        return Roles::isAdmin($session['rol'] ?? null);
    }

    /**
     * ¿Este envío se guarda como PROPUESTA en vez de escribir en la BD?
     *
     * Sí para el editor, siempre y en cualquier entorno: el admin la baja con
     * scripts/sync_propuestas_from_prod.php y la aplica en local, que es de
     * donde sale el .db bueno. El admin nunca propone: en local escribe
     * directo y fuera de local solo mira el panel — sus envíos ni llegan aquí,
     * los corta Auth::requireAuth() (ver Auth::soloLectura y docs/entornos.md).
     *
     * Cubre las fichas (marcha, banda, autor: con previsualización) y las
     * operaciones de PropuestaOps (disco, pestañas de la banda, Semana Santa,
     * acompañamientos; ver self::operar()). Lo que queda fuera —dedicatorias,
     * estilos, ingesta, enlaces candidatos, usuarios, alta de municipio, carga
     * de Málaga— es solo admin, y por tanto solo local.
     */
    public static function proposalMode(array $session): bool
    {
        return !self::isAdmin($session);
    }

    /**
     * Escritura de una pantalla del panel que no es un formulario de ficha
     * (pistas, etapas, Semana Santa, acompañamientos…). En modo propuesta NO
     * toca la BD: la encola como operación, con su descripción legible, y
     * vuelve a $volver avisando. Si no, la aplica y devuelve el resultado para
     * que el controlador redirija como siempre. Las dos vías ejecutan lo mismo,
     * PropuestaOps::aplicar(), al guardar o al aceptar la propuesta.
     *
     * @param array<string,mixed>  $params
     * @param array<string,string> $adjuntos ficheros ya validados (solo en modo propuesta)
     * @return array<string,mixed>
     */
    private static function operar(array $session, string $op, array $params, string $volver, array $adjuntos = []): array
    {
        if (self::proposalMode($session)) {
            try {
                // Sobre filas de contrato existentes: foto de cómo están ahora,
                // para no aplicar la propuesta si cambian antes de aceptarla.
                $params = PropuestaOps::conFoto($op, $params);
                PropuestaRepo::createOperacion(
                    $op, $params, (string) ($session['user'] ?? ''),
                    PropuestaOps::describir($op, $params), (string) parse_url($volver, PHP_URL_PATH), $adjuntos
                );
            } catch (PropuestaNoAdmitida $e) {
                Http::redirect(self::conParam($volver, 'err=' . rawurlencode($e->getMessage())), 302);
            }
            Http::redirect(self::conParam($volver, 'propuesta=1'), 302);
        }
        return PropuestaOps::aplicar($op, $params);
    }

    /** Añade un parámetro a una URL interna, antes del #fragmento. */
    private static function conParam(string $url, string $param): string
    {
        [$base, $frag] = array_pad(explode('#', $url, 2), 2, null);
        return $base . (str_contains($base, '?') ? '&' : '?') . $param . ($frag !== null ? '#' . $frag : '');
    }

    /**
     * Valida la portada subida y la deja normalizada junto a la futura
     * propuesta (el disco aún no se toca). [adjuntos, código de error].
     *
     * @return array{0:array<string,string>,1:?string}
     */
    private static function portadaParaPropuesta(): array
    {
        if (($_FILES['portada']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [[], null];
        $tmp = PropuestaRepo::rutaAdjuntoTemporal('webp');
        $err = Media::guardarPortadaEn($_FILES['portada'], $tmp);
        return $err === null ? [['portada' => $tmp], null] : [[], $err];
    }

    /** Recoge del POST los campos de $editable presentes (para una propuesta). */
    private static function postDatos(array $editable): array
    {
        $d = [];
        foreach ($editable as $f) {
            if (array_key_exists($f, $_POST)) $d[$f] = $_POST[$f];
        }
        return $d;
    }

    /**
     * Encola una propuesta del editor (no toca la BD) y redirige al panel con
     * aviso de confirmación.
     *
     * @param array<string,mixed> $datos
     * @param list<int> $autoresIds
     */
    private static function enqueueProposal(array $session, string $entidad, string $accion, ?int $targetId, array $datos, array $autoresIds, array $extra, string $formAction): never
    {
        try {
            PropuestaRepo::create($entidad, $accion, $targetId, $datos, $autoresIds, (string) ($session['user'] ?? ''), $extra);
        } catch (PropuestaNoAdmitida $e) {
            Http::redirect(self::conParam($formAction, 'err=' . rawurlencode($e->getMessage())), 302);
        }
        Http::redirect('/dashboard?propuesta=1', 302);
    }

    /**
     * Propuesta de EDICIÓN de una ficha: guarda solo los campos que el editor
     * cambia, cada uno con el valor que tenía al proponer ('base'), y los
     * autores solo si cambian (con los de entonces en 'autoresBase'). Al
     * aceptar, un campo cuyo valor actual ya no es su base es un conflicto que
     * el admin tiene que ver y confirmar; los campos que la propuesta no toca
     * nunca se reescriben, así que no se pisa lo cambiado después.
     *
     * @param list<string>        $editable
     * @param array<string,mixed> $current  ficha tal como está ahora
     * @param list<int>           $autoresPost   autores enviados (vacío si la entidad no tiene)
     * @param list<int>           $autoresActuales  ordenados
     */
    /**
     * Propuesta propia y pendiente de la que cuelga un alta (campo 'dependeDe'
     * del formulario), validada: la pide un editor, es suya, es de la
     * operación esperada y de esta localidad. Null si no se pidió colgar de
     * ninguna; si se pidió y no vale, redirige con error.
     *
     * @return array<string,mixed>|null
     */
    /**
     * Días y hermandades que $user ha propuesto en esta localidad y siguen sin
     * resolver: el editor puede colgarles hermandades y pasos sin esperar.
     *
     * @return list<array<string,mixed>>
     */
    private static function altasNominaPendientes(string $user, string $slug): array
    {
        return array_values(array_filter(
            PropuestaRepo::pendientesDe($user),
            static fn(array $p): bool => in_array($p['accion'] ?? '', ['nomina.dia.add', 'nomina.hermandad.add'], true)
                && is_string($p['datos']['localidad'] ?? null)
                && Slug::slugify((string) $p['datos']['localidad']) === $slug
        ));
    }

    private static function propuestaMadre(array $session, string $opMadre, string $slug, string $volver): ?array
    {
        $id = trim((string) ($_POST['dependeDe'] ?? ''));
        if ($id === '') return null;
        $madre = self::proposalMode($session) ? PropuestaRepo::propiaSinResolver((string) $session['user'], $id) : null;
        if ($madre === null || ($madre['accion'] ?? '') !== $opMadre
            || !is_string($madre['datos']['localidad'] ?? null)
            || Slug::slugify((string) $madre['datos']['localidad']) !== $slug) {
            Http::redirect(self::conParam($volver, 'err=DEPENDENCIA_INVALIDA'), 302);
        }
        return $madre;
    }

    private static function editorSubmitEdicion(array $session, string $entidad, int $targetId, array $editable, array $current, array $autoresPost, array $autoresActuales, string $formAction): never
    {
        $datos = [];
        $base = [];
        foreach ($editable as $f) {
            if (!array_key_exists($f, $_POST)) continue;
            if (self::changed($current[$f] ?? null, $_POST[$f])) {
                $datos[$f] = $_POST[$f];
                $base[$f] = $current[$f] ?? null;
            }
        }
        $cambianAutores = $entidad === 'marcha' && $autoresPost !== $autoresActuales;
        if ($datos === [] && !$cambianAutores) Http::redirect(self::conParam($formAction, 'nochanges=1'), 302);

        // La previsualización enseña la ficha completa como quedaría.
        $vista = array_intersect_key($current, array_flip($editable));
        foreach ($datos as $f => $v) $vista[$f] = $v;

        self::editorSubmit($session, $entidad, 'edit', $targetId, $vista, $autoresPost, $formAction, [
            'datos' => $datos,
            'autoresIds' => $cambianAutores ? $autoresPost : [],
            'extra' => ['formato' => 2, 'base' => $base] + ($cambianAutores ? ['autoresBase' => $autoresActuales] : []),
        ]);
    }

    /**
     * Envío del editor en dos pasos: primero previsualiza (cómo quedará la
     * ficha), y solo al confirmar (accion=enviar) se crea la propuesta. Preserva
     * los datos entre pasos reenviándolos como campos ocultos en la confirmación.
     *
     * @param array<string,mixed> $datos
     * @param list<int> $autoresIds
     */
    private static function editorSubmit(array $session, string $entidad, string $accion, ?int $targetId, array $datos, array $autoresIds, string $formAction, ?array $guardar = null): never
    {
        if (($_POST['accion'] ?? '') === 'enviar') {
            // $guardar: en una edición, solo lo que cambia y su valor base (ver
            // editorSubmitEdicion); en un alta, la ficha entera.
            $g = $guardar ?? ['datos' => $datos, 'autoresIds' => $autoresIds, 'extra' => []];
            self::enqueueProposal($session, $entidad, $accion, $targetId, $g['datos'], $g['autoresIds'], $g['extra'], $formAction); // redirige (never)
        }
        View::render('admin/propuesta_preview', [
            'session' => $session, 'entidad' => $entidad, 'accion' => $accion, 'targetId' => $targetId,
            'datos' => $datos, 'autoresIds' => array_values($autoresIds),
            'authors' => $entidad === 'marcha' ? Repo::autoresByIds($autoresIds) : [],
            'bandaNombre' => $entidad === 'marcha' ? self::bandaNombre($datos['BANDA_ESTRENO'] ?? null) : null,
            'formAction' => $formAction,
        ], ['title' => 'Previsualizar propuesta — Marchas de Cristo', 'noindex' => true]);
        exit;
    }

    // ── Login / logout ─────────────────────────────────────────────────────
    /**
     * Rinde el formulario de login emitiendo SIEMPRE un token CSRF de
     * pre-sesión fresco (cookie + campo oculto). Lo usan tanto el GET inicial
     * como cada rerender por error del POST, para que el campo oculto y la
     * cookie nunca queden desparejados (ver Auth::issueLoginCsrf).
     */
    private static function renderLogin(?string $error, string $username, int $status = 200): void
    {
        if ($status !== 200) {
            http_response_code($status);
        }
        $csrf = Auth::issueLoginCsrf();
        View::render(
            'admin/login',
            ['error' => $error, 'username' => $username, 'csrf' => $csrf],
            ['title' => 'Acceso — Marchas de Cristo', 'noindex' => true]
        );
    }

    public static function loginForm(): void
    {
        Http::noStore();
        if (Auth::currentSession() !== null) Http::redirect('/dashboard', 302);
        self::renderLogin(null, '');
    }

    public static function loginPost(): void
    {
        Http::noStore();
        $username = (string) ($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $fail = static function (string $msg, int $status) use ($username): void {
            self::renderLogin($msg, $username, $status);
        };

        if ($username === '' || $password === '') { $fail('Introduce usuario y contraseña.', 400); return; }
        if (strlen($username) > 120 || strlen($password) > 512) { $fail('Credenciales no válidas.', 400); return; }

        // CSRF de pre-sesión: la cookie (SameSite=Lax) y el campo oculto deben
        // coincidir; una petición forjada cross-site no lleva la cookie.
        $submittedCsrf = $_POST['_csrf'] ?? null;
        if (!Auth::checkLoginCsrf(is_string($submittedCsrf) ? $submittedCsrf : null)) {
            $fail('La sesión del formulario ha caducado. Recarga la página e inténtalo de nuevo.', 400);
            return;
        }

        $key = Auth::rateKey($username);
        $ipKey = Auth::rateKeyIp();
        // Se bloquea por el más restrictivo de los dos: por cuenta (ip:usuario) o
        // global por IP (password spraying).
        $retry = max(Auth::rateRetryAfter($key), Auth::rateRetryAfter($ipKey));
        if ($retry > 0) { $fail("Demasiados intentos. Reinténtalo en {$retry}s.", 429); return; }

        $row = Db::one('SELECT usuario, clave FROM usuarios WHERE usuario = ? LIMIT 1', [trim($username)]);
        // verifyPassword se ejecuta SIEMPRE, también si el usuario no existe:
        // contra un hash señuelo del mismo coste PBKDF2, para que el tiempo de
        // respuesta no delate qué usuarios existen (ver Auth::dummyHash).
        $stored = $row !== null ? (string) $row['clave'] : Auth::dummyHash();
        $passwordOk = Auth::verifyPassword($password, $stored);
        if ($row === null || !$passwordOk) {
            Auth::rateFail($key);
            Auth::rateFail($ipKey, (int) ($GLOBALS['config']['login_max_attempts_ip'] ?? 20));
            $fail('Usuario o contraseña incorrectos.', 401);
            return;
        }
        Auth::rateClear($key);
        Auth::rateClear($ipKey);

        $clave = (string) $row['clave'];
        if (Auth::isLegacyMd5($clave)) {
            $clave = Auth::hashPassword($password);
            Db::run('UPDATE usuarios SET clave = ? WHERE usuario = ?', [$clave, $row['usuario']]);
        }

        $ttl = (int) ($GLOBALS['config']['login_ttl_ms'] ?? 8 * 60 * 60 * 1000);
        $now = self::nowMs();
        $token = Auth::signSession([
            'user' => $row['usuario'],
            'iat' => $now,
            'exp' => $now + $ttl,
            'jti' => bin2hex(random_bytes(16)),
            // Huella de la clave: un reset o un cambio de contraseña invalida
            // este token (ver Auth::currentSession).
            'pv' => Auth::huellaClave($clave),
        ]);
        Auth::setSessionCookie($token);
        Http::redirect('/dashboard', 302);
    }

    public static function logout(): void
    {
        $session = Auth::currentSession();
        if ($session !== null && !Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) {
            Http::redirect('/dashboard', 302);
        }
        Auth::clearSessionCookie();
        Http::redirect('/login', 302);
    }

    // ── Dashboard ──────────────────────────────────────────────────────────
    public static function dashboard(): void
    {
        $session = Auth::requireAuth();
        $q = trim((string) ($_GET['q'] ?? ''));
        $qb = trim((string) ($_GET['qb'] ?? ''));
        $qd = trim((string) ($_GET['qd'] ?? ''));
        $marchas = [];
        $autores = [];
        $bandas = [];
        $discos = [];
        if ($q !== '') {
            $marchas = array_slice(Repo::searchMarchas('titulo=' . rawurlencode($q))['data'], 0, 15);
            $autores = array_slice(Repo::searchAutores('nombre=' . rawurlencode($q))['data'], 0, 15);
        }
        if ($qb !== '') {
            $bandas = array_slice(Repo::searchBandas('titulo=' . rawurlencode($qb))['data'], 0, 15);
        }
        $rol = $session['rol'];
        if ($qd !== '' && Roles::has($rol, 'disco.edit')) {
            $discos = AdminRepo::discoCandidatosPorTexto($qd, 15);
        }
        $notice = self::noticeFromQuery();
        $pendientes = self::isAdmin($session) ? PropuestaRepo::countPendientes() : 0;
        $proposalMode = self::proposalMode($session);
        $misPendientes = $proposalMode ? count(PropuestaRepo::pendientesDe($session['user'])) : 0;
        $dudasAcompanamientos = 0;
        if (Roles::has($rol, 'acompanamientos.edit')) {
            try {
                $dudasAcompanamientos = AcompanamientoDudaRepo::countPendientes();
            } catch (\Throwable $e) {
                // Tabla 013_acompanamiento_duda.sql aún no migrada en este host; el badge se queda a 0.
            }
        }
        $pendientesIngesta = self::isAdmin($session) ? IngestaRepo::countPendientes() : 0;
        $pendientesAcompanamiento = 0;
        if (Roles::has($rol, 'acompanamientos.edit')) {
            try {
                $pendientesAcompanamiento = AcompanamientoPendienteRepo::count();
            } catch (\Throwable $e) {
                // Tabla 017_acompanamiento_pendiente.sql aún no migrada en este host; el badge se queda a 0.
            }
        }
        View::render('admin/dashboard', compact('q', 'qb', 'qd', 'marchas', 'autores', 'bandas', 'discos', 'session', 'notice', 'pendientes', 'proposalMode', 'misPendientes', 'dudasAcompanamientos', 'pendientesIngesta', 'pendientesAcompanamiento'),
            ['title' => 'Panel de administración — Marchas de Cristo', 'noindex' => true]);
    }

    // ── Marcha: edición ──────────────────────────────────────────────────────
    public static function marchaEditForm(array $p): void
    {
        $session = Auth::requireCap('marcha.edit');
        $id = (string) $p['id'];
        $marcha = Repo::fetchMarchaRaw($id);
        if ($marcha === null) Http::notFound();
        // Enriquecer con nombre de banda para mostrarlo en el autocomplete del formulario.
        if (!empty($marcha['BANDA_ESTRENO'])) {
            $banda = Db::one('SELECT NOMBRE_BREVE FROM banda WHERE ID_BANDA = ?', [$marcha['BANDA_ESTRENO']]);
            $marcha['BANDA_NOMBRE'] = $banda !== null ? (string) $banda['NOMBRE_BREVE'] : '';
        }
        View::render('admin/marcha_form', [
            'mode' => 'edit', 'session' => $session, 'action' => "/dashboard/marcha/$id",
            'marcha' => $marcha, 'authors' => Repo::currentAutoresForMarcha($id),
            'proposalMode' => self::proposalMode($session),
            'enlaces' => EnlaceRepo::detalleDe('marcha', (int) $id),
            'notice' => self::noticeFromQuery(), 'error' => null,
        ], ['title' => "Editar marcha #$id — Marchas de Cristo", 'noindex' => true]);
    }

    public static function marchaEditPost(array $p): void
    {
        $session = Auth::requireCap('marcha.edit');
        $id = (string) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/marcha/$id?err=CSRF", 302);

        $current = Repo::fetchMarchaRaw($id);
        if ($current === null) Http::notFound();

        // Propuesta (editor siempre; cualquiera fuera de local): no escribe en la
        // BD, encola los campos del form. Ver self::proposalMode().
        if (self::proposalMode($session)) {
            $ids = self::postAutoresIds();
            if ($ids === []) Http::redirect("/dashboard/marcha/$id?err=AUTHORS_REQUIRED", 302);
            $curIds = array_map('intval', array_column(Repo::currentAutoresForMarcha($id), 'ID_AUTOR'));
            sort($curIds);
            self::editorSubmitEdicion($session, 'marcha', (int) $id, AdminRepo::EDITABLE_MARCHA, $current, $ids, $curIds, "/dashboard/marcha/$id");
        }

        // Delta de campos editables.
        $keys = [];
        $values = [];
        foreach (AdminRepo::EDITABLE_MARCHA as $f) {
            $sub = $_POST[$f] ?? null;
            if (self::changed($current[$f] ?? null, $sub)) {
                $keys[] = $f;
                $values[] = AdminRepo::normalize($sub);
            }
        }
        // Delta de autores.
        $curIds = array_map('intval', array_column(Repo::currentAutoresForMarcha($id), 'ID_AUTOR'));
        sort($curIds);
        $subIds = self::postAutoresIds();
        $authorChanged = $curIds !== $subIds;

        if ($keys === [] && !$authorChanged) Http::redirect("/dashboard/marcha/$id?nochanges=1", 302);

        if ($keys !== []) {
            $r = AdminRepo::editMarcha((int) $id, $keys, $values);
            if ($r['code'] === 'NOT_FOUND') Http::notFound();
            if ($r['code'] !== 'UPDATED') Http::redirect("/dashboard/marcha/$id?err=" . $r['code'], 302);
        }
        if ($authorChanged) {
            if ($subIds === []) Http::redirect("/dashboard/marcha/$id?err=AUTHORS_REQUIRED", 302);
            $r = AdminRepo::editMarchaAutores((int) $id, $subIds);
            if ($r['code'] !== 'UPDATED') Http::redirect("/dashboard/marcha/$id?err=" . $r['code'], 302);
        }
        Http::redirect("/dashboard/marcha/$id?saved=1", 302);
    }

    // ── Marcha: alta ─────────────────────────────────────────────────────────
    public static function marchaAddForm(): void
    {
        $session = Auth::requireCap('marcha.add');
        View::render('admin/marcha_form', [
            'mode' => 'add', 'session' => $session, 'action' => '/dashboard/marcha/add',
            'marcha' => self::marchaPrefillDesdeQuery() + ['TIPO' => 'MARCHA PROCESIONAL'], 'authors' => [],
            'proposalMode' => self::proposalMode($session),
            'volver' => self::volverSeguro($_GET['volver'] ?? null),
            'notice' => null, 'error' => null,
        ], ['title' => 'Añadir marcha — Marchas de Cristo', 'noindex' => true]);
    }

    /**
     * Valores con los que llega precargado el alta de marcha cuando se entra
     * desde otra pantalla del panel (hoy: una pista sin reconocer del
     * importador de discos). Es solo un borrador: se validan igual al enviar,
     * y el usuario los ve y los corrige antes de nada.
     *
     * @return array<string,mixed>
     */
    private static function marchaPrefillDesdeQuery(): array
    {
        $out = [];
        foreach (['TITULO', 'FECHA', 'TIPO', 'DEDICATORIA', 'LOCALIDAD', 'PROVINCIA', 'ESTILO'] as $campo) {
            $v = trim((string) ($_GET[$campo] ?? ''));
            if ($v !== '') $out[$campo] = $v;
        }
        $banda = (int) ($_GET['BANDA_ESTRENO'] ?? 0);
        if ($banda > 0) {
            $fila = Db::one('SELECT NOMBRE_BREVE FROM banda WHERE ID_BANDA = ?', [$banda]);
            if ($fila !== null) {
                $out['BANDA_ESTRENO'] = $banda;
                $out['BANDA_NOMBRE'] = (string) $fila['NOMBRE_BREVE'];
            }
        }
        return $out;
    }

    /**
     * Ruta de vuelta tras crear algo desde otra pantalla del panel. Solo se
     * admiten rutas internas del propio panel: un valor arbitrario aquí sería
     * un redirect abierto a un dominio de fuera.
     */
    private static function volverSeguro(mixed $raw): ?string
    {
        $v = trim((string) ($raw ?? ''));
        if ($v === '' || !str_starts_with($v, '/dashboard/')) return null;
        if (str_contains($v, "\n") || str_contains($v, "\r")) return null;
        return $v;
    }

    public static function marchaAddPost(): void
    {
        $session = Auth::requireCap('marcha.add');
        $fields = [];
        foreach (AdminRepo::INSERTABLE_MARCHA as $f) $fields[$f] = $_POST[$f] ?? '';
        $ids = self::postAutoresIds();

        $volver = self::volverSeguro($_POST['volver'] ?? null);
        $reRender = static function (string $err) use ($session, $fields, $ids, $volver): void {
            http_response_code(400);
            View::render('admin/marcha_form', [
                'mode' => 'add', 'session' => $session, 'action' => '/dashboard/marcha/add',
                'marcha' => $fields, 'authors' => Repo::autoresByIds($ids),
                'proposalMode' => self::proposalMode($session), 'volver' => $volver,
                'notice' => null, 'error' => $err,
            ], ['title' => 'Añadir marcha — Marchas de Cristo', 'noindex' => true]);
        };

        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) { $reRender('CSRF'); return; }

        // Propuesta en lugar de escritura directa: editor siempre, y cualquier
        // usuario fuera de local. Ver self::proposalMode().
        if (self::proposalMode($session)) {
            if ($ids === []) { $reRender('AUTHORS_REQUIRED'); return; }
            self::editorSubmit($session, 'marcha', 'add', null, $fields, $ids, '/dashboard/marcha/add');
        }

        $r = AdminRepo::addMarcha($fields, $ids);
        if (($r['code'] ?? '') === 'CREATED') {
            // Si se venía de otra pantalla (importador de pistas), se vuelve
            // allí en vez de a la ficha nueva: la tarea de origen sigue a medias.
            $destino = $volver !== null
                ? $volver . (str_contains($volver, '?') ? '&' : '?') . 'nueva=' . (int) $r['marchaId']
                : '/dashboard/marcha/' . $r['marchaId'] . '?created=1';
            Http::redirect($destino, 302);
        }
        $reRender($r['code'] ?? 'ERROR');
    }

    // ── Marcha: curación de estilo (CCTT / AM) ──────────────────────────────
    public static function estiloList(): void
    {
        $session = Auth::requireAdmin();
        $filters = [
            'estado' => (string) ($_GET['estado'] ?? 'pendiente'),
            'q' => trim((string) ($_GET['q'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Repo::marchasEstiloAdmin($filters, $page);
        $backParams = array_filter($filters, static fn(string $v): bool => $v !== '');
        if ($page > 1) $backParams['page'] = $page;
        View::render('admin/estilo_list', [
            'session' => $session, 'filters' => $filters, 'page' => $page,
            'result' => $result, 'counts' => Repo::marchaEstiloCounts(), 'backQs' => http_build_query($backParams),
            'notice' => self::noticeFromQuery(),
        ], ['title' => 'Estilo de marcha (CCTT/AM) — Marchas de Cristo', 'noindex' => true]);
    }

    /** Reconstruye de forma segura la query de filtros de /dashboard/estilos a partir de un string arbitrario. */
    private static function estiloBackQuery(string $raw): string
    {
        parse_str($raw, $parsed);
        $allowed = array_intersect_key($parsed, array_flip(['estado', 'q', 'page']));
        return http_build_query($allowed);
    }

    public static function estiloAssignPost(): void
    {
        $session = Auth::requireAdmin();
        $back = self::estiloBackQuery((string) ($_POST['ref'] ?? ''));
        $sep = $back !== '' ? '&' : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/estilos?$back{$sep}err=CSRF", 302);

        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        $estilo = (string) ($_POST['estilo'] ?? '');
        $r = AdminRepo::assignEstiloVarios($ids, $estilo);
        if (($r['code'] ?? '') !== 'ASSIGNED') Http::redirect("/dashboard/estilos?$back{$sep}err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/estilos?$back{$sep}asignadas=" . $r['count'], 302);
    }

    // ── Autor: edición ───────────────────────────────────────────────────────
    public static function autorEditForm(array $p): void
    {
        $session = Auth::requireCap('autor.edit');
        $id = (string) $p['id'];
        $autor = Repo::fetchAutorRaw($id);
        if ($autor === null) Http::notFound();
        View::render('admin/autor_form', [
            'mode' => 'edit', 'session' => $session, 'action' => "/dashboard/autor/$id",
            'autor' => $autor, 'proposalMode' => self::proposalMode($session),
            'notice' => self::noticeFromQuery(), 'error' => null,
        ], ['title' => "Editar compositor #$id — Marchas de Cristo", 'noindex' => true]);
    }

    public static function autorEditPost(array $p): void
    {
        $session = Auth::requireCap('autor.edit');
        $id = (string) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/autor/$id?err=CSRF", 302);

        $current = Repo::fetchAutorRaw($id);
        if ($current === null) Http::notFound();

        // Propuesta en lugar de escritura directa: editor siempre, y cualquier
        // usuario fuera de local. Ver self::proposalMode().
        if (self::proposalMode($session)) {
            self::editorSubmitEdicion($session, 'autor', (int) $id, AdminRepo::EDITABLE_AUTOR, $current, [], [], "/dashboard/autor/$id");
        }

        $keys = [];
        $values = [];
        foreach (AdminRepo::EDITABLE_AUTOR as $f) {
            $sub = $_POST[$f] ?? null;
            if (self::changed($current[$f] ?? null, $sub)) {
                $keys[] = $f;
                $values[] = AdminRepo::normalize($sub);
            }
        }
        if ($keys === []) Http::redirect("/dashboard/autor/$id?nochanges=1", 302);

        $r = AdminRepo::editAutor((int) $id, $keys, $values);
        if ($r['code'] !== 'UPDATED') Http::redirect("/dashboard/autor/$id?err=" . $r['code'], 302);
        Http::redirect("/dashboard/autor/$id?saved=1", 302);
    }

    // ── Autor: alta ──────────────────────────────────────────────────────────
    public static function autorAddForm(): void
    {
        $session = Auth::requireCap('autor.add');
        // Prefill opcional desde ?nombre=Nombre Apellidos (p.ej. enlace "crear
        // compositor" desde la revisión de ingesta): el último token se asume
        // apellidos, el resto nombre. Es solo un punto de partida editable.
        $prefill = trim((string) ($_GET['nombre'] ?? ''));
        $autor = [];
        if ($prefill !== '') {
            $parts = preg_split('/\s+/', $prefill) ?: [];
            $autor['APELLIDOS'] = array_pop($parts);
            $autor['NOMBRE'] = implode(' ', $parts);
        }
        View::render('admin/autor_form', [
            'mode' => 'add', 'session' => $session, 'action' => '/dashboard/autor/add',
            'autor' => $autor, 'proposalMode' => self::proposalMode($session),
            'notice' => null, 'error' => null,
        ], ['title' => 'Añadir compositor — Marchas de Cristo', 'noindex' => true]);
    }

    public static function autorAddPost(): void
    {
        $session = Auth::requireCap('autor.add');
        $fields = [];
        foreach (AdminRepo::EDITABLE_AUTOR as $f) $fields[$f] = $_POST[$f] ?? '';

        $reRender = static function (string $err) use ($session, $fields): void {
            http_response_code(400);
            View::render('admin/autor_form', [
                'mode' => 'add', 'session' => $session, 'action' => '/dashboard/autor/add',
                'autor' => $fields, 'proposalMode' => self::proposalMode($session), 'notice' => null, 'error' => $err,
            ], ['title' => 'Añadir compositor — Marchas de Cristo', 'noindex' => true]);
        };

        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) { $reRender('CSRF'); return; }

        // Propuesta en lugar de escritura directa: editor siempre, y cualquier
        // usuario fuera de local. Ver self::proposalMode().
        if (self::proposalMode($session)) {
            self::editorSubmit($session, 'autor', 'add', null, $fields, [], '/dashboard/autor/add');
        }

        $r = AdminRepo::addAutor($fields);
        if (($r['code'] ?? '') === 'CREATED') Http::redirect('/dashboard/autor/' . $r['autorId'] . '?created=1', 302);
        $reRender($r['code'] ?? 'ERROR');
    }

    // ── Banda: edición + relaciones de linaje (banda_relacion) ───────────────
    public static function bandaEditForm(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (string) $p['id'];
        $banda = Repo::fetchBandaRaw($id);
        if ($banda === null) Http::notFound();
        // Pestaña de acompañamientos: sin la migración 019 (manual en el host)
        // la ficha se sigue editando y la pestaña avisa de qué falta, en vez de un 500.
        $acomp = [];
        $acompNomina = [];
        $acompError = null;
        try {
            $acomp = Repo::acompanamientosDeBandaAdmin((int) $id);
            $acompNomina = NominaRepo::datosAltaBanda();
        } catch (\Throwable $e) {
            error_log('[dashboard/banda acompanamientos] ' . $e->getMessage());
            $acompError = 'Faltan tablas de acompañamientos en este host — aplica las migraciones de app/tools/sql/ (migrate_ingest.php), hasta 019_localidad_provincia.sql.';
        }
        View::render('admin/banda_form', [
            'session' => $session, 'banda' => $banda, 'action' => "/dashboard/banda/$id",
            'relaciones' => Repo::bandaRelaciones($id),
            'etapas' => Repo::bandaEtapas((int) $id),
            'tipos' => AdminRepo::RELACION_TIPOS,
            'proposalMode' => self::proposalMode($session),
            'enlaces' => EnlaceRepo::publicadosDe('banda', (int) $id),
            'acomp' => $acomp, 'acompNomina' => $acompNomina, 'acompError' => $acompError,
            'anioAbierto' => (int) ($_GET['anio'] ?? 0), // tras guardar en un año, ese queda abierto
            'provincias' => MunicipioRepo::provincias(),
            'notice' => self::noticeFromQuery(), 'error' => null,
        ], ['title' => "Editar banda #$id — Marchas de Cristo", 'noindex' => true]);
    }

    public static function bandaEditPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (string) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/banda/$id?err=CSRF", 302);

        $current = Repo::fetchBandaRaw($id);
        if ($current === null) Http::notFound();

        // Propuesta en lugar de escritura directa (solo campos básicos): editor
        // siempre, y cualquier usuario fuera de local. Ver self::proposalMode().
        if (self::proposalMode($session)) {
            self::editorSubmitEdicion($session, 'banda', (int) $id, AdminRepo::EDITABLE_BANDA, $current, [], [], "/dashboard/banda/$id");
        }

        $keys = [];
        $values = [];
        foreach (AdminRepo::EDITABLE_BANDA as $f) {
            $sub = $_POST[$f] ?? null;
            if (self::changed($current[$f] ?? null, $sub)) {
                $keys[] = $f;
                $values[] = AdminRepo::normalize($sub);
            }
        }
        if ($keys === []) Http::redirect("/dashboard/banda/$id?nochanges=1", 302);

        $r = AdminRepo::editBanda((int) $id, $keys, $values);
        if ($r['code'] !== 'UPDATED') Http::redirect("/dashboard/banda/$id?err=" . $r['code'], 302);
        Http::redirect("/dashboard/banda/$id?saved=1", 302);
    }

    // ── Banda: alta ──────────────────────────────────────────────────────────
    public static function bandaAddForm(): void
    {
        $session = Auth::requireCap('banda.add');
        View::render('admin/banda_add', [
            'session' => $session, 'banda' => [], 'action' => '/dashboard/banda/add',
            'proposalMode' => self::proposalMode($session), 'notice' => null, 'error' => null,
        ], ['title' => 'Añadir banda — Marchas de Cristo', 'noindex' => true]);
    }

    public static function bandaAddPost(): void
    {
        $session = Auth::requireCap('banda.add');
        $fields = [];
        foreach (AdminRepo::EDITABLE_BANDA as $f) $fields[$f] = $_POST[$f] ?? '';

        $reRender = static function (string $err) use ($session, $fields): void {
            http_response_code(400);
            View::render('admin/banda_add', [
                'session' => $session, 'banda' => $fields, 'action' => '/dashboard/banda/add',
                'proposalMode' => self::proposalMode($session), 'notice' => null, 'error' => $err,
            ], ['title' => 'Añadir banda — Marchas de Cristo', 'noindex' => true]);
        };

        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) { $reRender('CSRF'); return; }

        // Propuesta en lugar de escritura directa: editor siempre, y cualquier
        // usuario fuera de local. Ver self::proposalMode().
        if (self::proposalMode($session)) {
            if (trim((string) ($fields['NOMBRE_BREVE'] ?? '')) === '') { $reRender('NOMBRE_REQUERIDO'); return; }
            self::editorSubmit($session, 'banda', 'add', null, $fields, [], '/dashboard/banda/add');
        }

        $r = AdminRepo::addBanda($fields);
        if (($r['code'] ?? '') === 'CREATED') Http::redirect('/dashboard/banda/' . $r['bandaId'] . '?created=1', 302);
        $reRender($r['code'] ?? 'ERROR');
    }

    public static function bandaRelacionAddPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/banda/$id?err=CSRF", 302);

        $otra = (int) ($_POST['otraBanda'] ?? 0);
        // Sin otra banda no hay relación: se corta aquí también en modo propuesta
        // (mismos códigos que AdminRepo::addRelacion).
        if ($otra <= 0) Http::redirect("/dashboard/banda/$id?err=INVALID_BANDA", 302);
        if ($otra === $id) Http::redirect("/dashboard/banda/$id?err=SAME_BANDA", 302);
        // direccion=saliente → esta banda es ORIGEN (→ otra); entrante → esta es DESTINO.
        $entrante = ($_POST['direccion'] ?? 'saliente') === 'entrante';
        [$origen, $destino] = $entrante ? [$otra, $id] : [$id, $otra];

        $str = static fn(string $k): ?string => is_string($_POST[$k] ?? null) ? (string) $_POST[$k] : null;
        $r = self::operar($session, 'banda.relacion.add', [
            'idBanda' => $id, 'origen' => $origen, 'destino' => $destino, 'tipo' => (string) ($_POST['tipo'] ?? ''),
            'fechaInicio' => $str('fecha_inicio'), 'fechaFin' => $str('fecha_fin'), 'nota' => $str('nota'),
        ], "/dashboard/banda/$id");
        if (($r['code'] ?? '') === 'CREATED') Http::redirect("/dashboard/banda/$id?created=1", 302);
        Http::redirect("/dashboard/banda/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function bandaRelacionDeletePost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        $rel = (int) $p['rel'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/banda/$id?err=CSRF", 302);
        $r = self::operar($session, 'banda.relacion.delete', ['idBanda' => $id, 'idRelacion' => $rel], "/dashboard/banda/$id");
        if (($r['code'] ?? '') === 'DELETED') Http::redirect("/dashboard/banda/$id?deleted=1", 302);
        Http::redirect("/dashboard/banda/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function bandaEtapaAddPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/banda/$id?err=CSRF", 302);
        $str = static fn(string $k): ?string => is_string($_POST[$k] ?? null) ? (string) $_POST[$k] : null;
        $r = self::operar($session, 'banda.etapa.add', [
            'idBanda' => $id, 'anioInicio' => $str('anio_inicio'), 'anioFin' => $str('anio_fin'), 'nota' => $str('nota'),
        ], "/dashboard/banda/$id");
        if (($r['code'] ?? '') === 'CREATED') Http::redirect("/dashboard/banda/$id?created=1", 302);
        Http::redirect("/dashboard/banda/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function bandaEtapaDeletePost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/banda/$id?err=CSRF", 302);
        $r = self::operar($session, 'banda.etapa.delete', ['idBanda' => $id, 'idEtapa' => (int) $p['etapa']], "/dashboard/banda/$id");
        if (($r['code'] ?? '') === 'DELETED') Http::redirect("/dashboard/banda/$id?etapaBorrada=1", 302);
        Http::redirect("/dashboard/banda/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    /** Vuelta a la pestaña de acompañamientos de la ficha, con el año tocado abierto. */
    private static function volverAcompBanda(int $id, string $qs, int $anio = 0): never
    {
        Http::redirect("/dashboard/banda/$id?$qs" . ($anio > 0 ? "&anio=$anio" : '') . '#tab-acompanamientos', 302);
    }

    /** La misma pestaña, como $volver de una propuesta. */
    private static function urlAcompBanda(int $id, int $anio): string
    {
        return "/dashboard/banda/$id" . ($anio > 0 ? "?anio=$anio" : '') . '#tab-acompanamientos';
    }

    /** Campos del formulario de la pestaña, en la forma de NominaRepo::planDestino. */
    private static function postDestinoAcomp(): array
    {
        $str = static fn(string $k): string => is_string($_POST[$k] ?? null) ? (string) $_POST[$k] : '';
        return [
            'localidad' => $str('LOCALIDAD'), 'provincia' => $str('PROVINCIA'), 'dia' => $str('DIA'),
            'hermandad' => $str('HERMANDAD'), 'paso' => $str('PASO'),
        ];
    }

    /** Alta de acompañamientos desde la pestaña de la ficha, ver NominaRepo::altaDesdeBanda. */
    public static function bandaAcompanamientoAddPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        $anioInicio = (int) ($_POST['ANIO_INICIO'] ?? 0);
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcompBanda($id, 'err=CSRF', $anioInicio);
        $anioFin = trim((string) ($_POST['ANIO_FIN'] ?? '')) !== '' ? (int) $_POST['ANIO_FIN'] : $anioInicio;
        try {
            $volver = self::urlAcompBanda($id, $anioFin);
            $params = self::prepararAltaAcomp($session, [
                'idBanda' => $id, 'destino' => self::postDestinoAcomp(), 'anioInicio' => $anioInicio, 'anioFin' => $anioFin,
            ], $volver);
            $r = self::operar($session, 'banda.acomp.add', $params, $volver);
        } catch (\Throwable $e) {
            error_log('[dashboard/banda/acompanamiento] ' . $e->getMessage());
            self::volverAcompBanda($id, 'err=TABLA_NO_MIGRADA', $anioInicio);
        }
        if (($r['code'] ?? '') !== 'CREATED') self::volverAcompBanda($id, 'err=' . ($r['code'] ?? 'ERROR'), $anioInicio);
        $qs = 'creados=' . ($r['creados'] ?? 0) . '&existentes=' . ($r['existentes'] ?? 0);
        if (($r['nuevos'] ?? []) !== []) $qs .= '&nomina=' . rawurlencode(implode(', ', $r['nuevos']));
        self::volverAcompBanda($id, $qs, $anioFin);
    }

    /** Edición de un acompañamiento (una fila de un año), ver NominaRepo::editarDesdeBanda. */
    public static function bandaAcompanamientoEditarPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        $anio = (int) ($_POST['ANIO_INICIO'] ?? 0);
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcompBanda($id, 'err=CSRF', $anio);
        try {
            $params = ['idBanda' => $id, 'idContrato' => (int) $p['contrato'], 'destino' => self::postDestinoAcomp(), 'anio' => $anio];
            if (self::proposalMode($session)) {
                // Solo informativo: la edición tiene reglas propias para conservar
                // datos antiguos (ver NominaRepo::editarDesdeBanda), así que un
                // destino que aquí no cuadre no se rechaza; se ve al aceptar.
                $sim = NominaRepo::simularDestino($params['destino']);
                if ($sim['code'] === 'OK' && ($sim['nuevos'] ?? []) !== []) $params['nuevos'] = $sim['nuevos'];
            }
            $r = self::operar($session, 'banda.acomp.edit', $params, self::urlAcompBanda($id, $anio));
        } catch (\Throwable $e) {
            error_log('[dashboard/banda/acompanamiento/editar] ' . $e->getMessage());
            self::volverAcompBanda($id, 'err=TABLA_NO_MIGRADA', $anio);
        }
        if (($r['code'] ?? '') !== 'UPDATED') self::volverAcompBanda($id, 'err=' . ($r['code'] ?? 'ERROR'), $anio);
        $qs = 'editado=1';
        if (($r['nuevos'] ?? []) !== []) $qs .= '&nomina=' . rawurlencode(implode(', ', $r['nuevos']));
        self::volverAcompBanda($id, $qs, $anio);
    }

    /** Importa a un año todos los acompañamientos de otro año de la banda, ver NominaRepo::copiarAnioDeBanda. */
    public static function bandaAcompanamientoImportarPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        $anio = (int) ($_POST['ANIO'] ?? 0);
        $origen = (int) ($_POST['ORIGEN'] ?? 0);
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcompBanda($id, 'err=CSRF', $anio);
        $r = self::operar($session, 'banda.acomp.importar', ['idBanda' => $id, 'origen' => $origen, 'anio' => $anio], self::urlAcompBanda($id, $anio));
        if (($r['code'] ?? '') !== 'CREATED') self::volverAcompBanda($id, 'err=' . ($r['code'] ?? 'ERROR'), $anio);
        self::volverAcompBanda($id, "importados={$r['creados']}&desde=$origen&yaEstaban={$r['existentes']}", $anio);
    }

    public static function bandaAcompanamientoBorrarPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        $anio = (int) ($_POST['ANIO'] ?? 0);
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcompBanda($id, 'err=CSRF', $anio);
        $r = self::operar($session, 'banda.acomp.delete', ['idBanda' => $id, 'ids' => self::parseContratoIds($_POST['ids'] ?? null)], self::urlAcompBanda($id, $anio));
        if (($r['code'] ?? '') === 'DELETED') self::volverAcompBanda($id, 'borrados=' . ($r['borrados'] ?? 0), $anio);
        self::volverAcompBanda($id, 'err=' . ($r['code'] ?? 'ERROR'), $anio);
    }

    // ── Acompañamientos / contratos (N-04/N-05, rehecho 2026-08-29): alta en
    // bloque por rango de años, organizado por localidad → hermandad → paso,
    // igual que la página pública. Reemplaza al panel de /dashboard/temporada
    // (por año). ─────────────────────────────────────────────────────────────

    /** @return list<int> */
    private static function parseContratoIds(mixed $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') return [];
        $ids = array_map('intval', explode(',', $raw));
        return array_values(array_filter($ids, static fn(int $id): bool => $id > 0));
    }

    public static function acompanamientosIndexAdmin(): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $localidades = [];
        try {
            $localidades = Repo::acompanamientosLocalidades();
        } catch (\Throwable $e) {
            error_log('[dashboard/acompanamientos] ' . $e->getMessage());
        }
        View::render('admin/acompanamientos_index', [
            'session' => $session,
            'grupos' => self::localidadesPorProvincia(array_map('strval', array_column($localidades, 'LOCALIDAD'))),
            'conteos' => array_column($localidades, 'N', 'LOCALIDAD'),
            'proposalMode' => self::proposalMode($session),
            'notice' => self::noticeFromQuery(),
        ], ['title' => 'Acompañamientos — Marchas de Cristo', 'noindex' => true]);
    }

    /** Igual que semanaSantaCrearPost: una localidad que ya exista (por slug)
     *  o una nueva, que viaja por query con su provincia del catálogo de
     *  municipios y se crea al dar de alta el primer contrato. Lo único que
     *  escribe es la provincia de una localidad existente que no la tenía. */
    public static function acompanamientosCrearPost(): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect('/dashboard/acompanamientos?err=CSRF', 302);
        [$localidad, $provincia] = self::parMunicipioPosteado('/dashboard/acompanamientos');
        $slug = Slug::slugify($localidad);
        $existente = Repo::resolverLocalidadPorSlug($slug) ?? NominaRepo::resolverLocalidadPorSlug($slug);
        if ($existente !== null) {
            $actual = NominaRepo::provinciasDeLocalidades()[$existente] ?? null;
            // Mismo nombre en otra provincia: la clave es solo el nombre.
            if ($actual !== null && $actual !== $provincia) Http::redirect('/dashboard/acompanamientos?err=PROVINCIA_DISTINTA', 302);
            if ($actual === null) self::operar($session, 'localidad.provincia', ['localidad' => $existente, 'provincia' => $provincia], '/dashboard/acompanamientos/' . $slug);
            Http::redirect('/dashboard/acompanamientos/' . $slug, 302);
        }
        Http::redirect('/dashboard/acompanamientos/' . $slug . '?nueva=' . rawurlencode($localidad) . '&provincia=' . rawurlencode($provincia), 302);
    }

    public static function acompanamientosAdmin(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        $notice = self::noticeFromQuery();
        $localidad = null;
        $hermandades = [];
        $nomina = null;
        $anio = self::anioAcomp();
        $anios = [];

        // Igual que Pages::acompanamientos(): la tabla `contrato` puede no
        // estar migrada aún en este host (mecanismo manual, como P-07). Sin
        // este fallback el panel da un 500 crudo en vez de avisar de qué falta.
        try {
            $localidad = Repo::resolverLocalidadPorSlug($slug) ?? NominaRepo::resolverLocalidadPorSlug($slug);
            if ($localidad !== null && NominaRepo::tieneNomina($localidad)) {
                // Con nómina en /dashboard/semana-santa, los acompañamientos se
                // colocan sobre sus días/hermandades/pasos; en $hermandades
                // quedan solo los de hermandades que aún no están en la nómina.
                $r = NominaRepo::acompanamientosPorNomina($localidad, $anio);
                $nomina = $r['dias'];
                $hermandades = $r['fuera'];
            } elseif ($localidad !== null) {
                $filas = Repo::acompanamientosPorLocalidad($localidad);
                if ($anio !== null) $filas = array_values(array_filter($filas, static fn ($f) => (int) $f['ANIO'] === $anio));
                $hermandades = Repo::agruparAcompanamientos($filas);
            }
            if ($localidad !== null) $anios = Repo::aniosAcompanamientos($localidad);
        } catch (\Throwable $e) {
            error_log('[dashboard/acompanamientos] ' . $e->getMessage());
            $notice = ['type' => 'error', 'msg' => 'La tabla contrato no existe todavía en este host — falta aplicar la migración 005_contrato.sql / 009_contrato_localidad.sql (migrate_ingest.php vía Plesk, con PHP 8.4 seleccionado).'];
        }

        // Localidad todavía sin ningún contrato: solo se admite si viene del
        // formulario "Localidad nueva" de acompanamientosCrearPost (?nueva=),
        // que ya comprobó que su slug coincide con este. Cualquier otro slug
        // desconocido es 404, igual que en la página pública.
        $esNueva = false;
        $provincia = null;
        if ($localidad === null) {
            $nueva = trim((string) ($_GET['nueva'] ?? ''));
            $provincia = trim((string) ($_GET['provincia'] ?? ''));
            if ($nueva !== '' && Slug::slugify($nueva) === $slug && MunicipioRepo::esProvinciaValida($provincia)) {
                $localidad = $nueva;
                $esNueva = true;
            } else {
                Http::notFound();
            }
        }

        View::render('admin/acompanamientos', [
            'session' => $session, 'slug' => $slug, 'localidad' => $localidad, 'esNueva' => $esNueva,
            'provincia' => $provincia,
            'hermandades' => $hermandades,
            'nomina' => $nomina,
            'anio' => $anio, 'anios' => $anios,
            'proposalMode' => self::proposalMode($session),
            'provinciaLocalidad' => $esNueva ? $provincia : (NominaRepo::provinciasDeLocalidades()[$localidad] ?? null),
            'provincias' => MunicipioRepo::provincias(),
            'acompNomina' => self::proposalMode($session) ? self::nominaParaAlta($localidad) : [],
            'bandasPropuestas' => self::proposalMode($session) ? self::bandasPropuestasDe((string) ($session['user'] ?? '')) : [],
            'notice' => $notice,
        ], ['title' => "Acompañamientos — $localidad" . ($anio !== null ? " $anio" : '') . " — Marchas de Cristo", 'noindex' => true,
            // con nómina: hermandad y sus pasos en dos columnas, como en /dashboard/semana-santa
            'ancho' => $nomina !== null]);
    }

    /**
     * Nómina de UNA localidad en la forma de NominaRepo::datosAltaBanda(),
     * para el predictivo del alta. Vacía si la localidad aún no tiene
     * Semana Santa (o falta la tabla en este host).
     *
     * @return array<string,array<string,mixed>>
     */
    private static function nominaParaAlta(string $localidad): array
    {
        try {
            $todo = NominaRepo::datosAltaBanda();
        } catch (\Throwable $e) {
            return [];
        }
        return isset($todo[$localidad]) ? [$localidad => $todo[$localidad]] : [];
    }

    /**
     * Altas de banda propuestas por $user y aún sin resolver: un acompañamiento
     * puede colgar de ellas sin esperar a que se acepten.
     *
     * @return list<array{id:string,nombre:string}>
     */
    private static function bandasPropuestasDe(string $user): array
    {
        $out = [];
        foreach (PropuestaRepo::pendientesDe($user) as $p) {
            if (($p['entidad'] ?? '') !== 'banda' || ($p['accion'] ?? '') !== 'add') continue;
            $out[] = ['id' => (string) $p['id'], 'nombre' => trim((string) ($p['datos']['NOMBRE_BREVE'] ?? '')) ?: (string) $p['id']];
        }
        return $out;
    }

    /** Vista por año de /dashboard/acompanamientos/{localidad} (?anio=AAAA):
     *  los formularios la llevan en su action para volver a ella tras guardar. */
    private static function anioAcomp(): ?int
    {
        $a = filter_var($_GET['anio'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 2100]]);
        return $a === false ? null : $a;
    }

    private static function volverAcomp(string $slug, string $qs): never
    {
        $anio = self::anioAcomp();
        $orden = ($_GET['orden'] ?? '') === 'asc' ? '&orden=asc' : '';
        Http::redirect("/dashboard/acompanamientos/$slug?$qs" . ($anio !== null ? "&anio=$anio" : '') . $orden, 302);
    }

    /** La vista actual de la localidad (año y orden incluidos), como $volver de una propuesta. */
    private static function urlAcomp(string $slug): string
    {
        $q = array_filter([
            'anio' => self::anioAcomp(),
            'orden' => ($_GET['orden'] ?? '') === 'asc' ? 'asc' : null,
        ], static fn($v): bool => $v !== null);
        return "/dashboard/acompanamientos/$slug" . ($q !== [] ? '?' . http_build_query($q) : '');
    }

    /**
     * Comprueba un alta de acompañamiento con destino libre (acomp.alta y
     * banda.acomp.add) ANTES de encolarla como propuesta: lo que no podría
     * aplicarse vuelve al editor con su error en el momento, en vez de
     * descubrirse al aceptar. Añade a los parámetros la lista de lo que el
     * alta crea en Semana Santa, para la revisión. El admin en local no pasa
     * por aquí: aplica directamente y NominaRepo valida lo mismo.
     *
     * Para el editor, además, las reglas del pipeline: no se registran pasos
     * de Virgen (ver NominaRepo::esPasoDeVirgen).
     *
     * @param array<string,mixed> $params idBanda (o refs.idBanda), destino, anioInicio, anioFin, tramo
     * @return array<string,mixed>
     */
    private static function prepararAltaAcomp(array $session, array $params, string $volver): array
    {
        if (!self::proposalMode($session)) return $params;
        $destino = (array) ($params['destino'] ?? []);
        $porRef = isset(((array) ($params['refs'] ?? []))['idBanda']);
        $v = NominaRepo::validarAlta(
            $porRef ? null : (int) ($params['idBanda'] ?? 0),
            (int) ($params['anioInicio'] ?? 0), (int) ($params['anioFin'] ?? 0),
            (string) ($params['tramo'] ?? ''), trim((string) ($destino['paso'] ?? ''))
        );
        if ($v !== null) Http::redirect(self::conParam($volver, 'err=' . $v['code']), 302);
        if (!self::isAdmin($session) && NominaRepo::esPasoDeVirgen((string) ($destino['paso'] ?? ''))) {
            Http::redirect(self::conParam($volver, 'err=PASO_DE_VIRGEN'), 302);
        }
        $sim = NominaRepo::simularDestino($destino);
        if ($sim['code'] !== 'OK') Http::redirect(self::conParam($volver, 'err=' . $sim['code']), 302);
        if (($sim['nuevos'] ?? []) !== []) $params['nuevos'] = $sim['nuevos'];
        return $params;
    }

    /**
     * Alta de acompañamiento desde la pantalla de la localidad con destino
     * libre: día, hermandad y paso se eligen de la nómina o se escriben, y lo
     * que falte se crea en Semana Santa junto con el acompañamiento (la misma
     * operación que el alta desde la ficha de banda, NominaRepo::altaDesdeBanda).
     * Vale también para una localidad sin Semana Santa todavía: la propuesta
     * lleva la localidad, sus días, hermandades y pasos nuevos y el acompañamiento,
     * y se acepta o se rechaza de una vez.
     *
     * La banda puede ser una que el mismo editor ha propuesto y aún no se ha
     * aceptado (campo dependeDeBanda): se resuelve al aceptar (PropuestaRepo::resolverRefs).
     */
    public static function acompanamientosAltaPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        $localidad = Repo::resolverLocalidadPorSlug($slug) ?? NominaRepo::resolverLocalidadPorSlug($slug);
        $provincia = $localidad !== null ? (NominaRepo::provinciasDeLocalidades()[$localidad] ?? null) : null;
        $volver = self::urlAcomp($slug);
        if ($localidad === null || $provincia === null) {
            // Localidad nueva, o existente sin provincia: el par viene del
            // formulario y se valida contra el catálogo de municipios.
            $volverNueva = $localidad === null ? '/dashboard/acompanamientos' : "/dashboard/acompanamientos/$slug";
            [$posted, $provincia] = self::parMunicipioPosteado($volverNueva);
            if (Slug::slugify($posted) !== $slug) Http::redirect(self::conParam($volverNueva, 'err=LOCALIDAD_INVALIDA'), 302);
            if ($localidad === null) {
                $localidad = $posted;
                $volver = "/dashboard/acompanamientos/$slug?" . http_build_query(['nueva' => $posted, 'provincia' => $provincia]);
            }
        }
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect(self::conParam($volver, 'err=CSRF'), 302);

        $str = static fn(string $k): string => is_string($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : '';
        $anioInicio = (int) ($_POST['ANIO_INICIO'] ?? 0);
        $params = [
            'idBanda' => (int) ($_POST['ID_BANDA'] ?? 0),
            'destino' => [
                'localidad' => $localidad, 'provincia' => (string) $provincia,
                'dia' => $str('DIA'), 'hermandad' => $str('HERMANDAD'), 'paso' => $str('PASO'),
            ],
            'anioInicio' => $anioInicio,
            'anioFin' => $str('ANIO_FIN') !== '' ? (int) $_POST['ANIO_FIN'] : $anioInicio,
            'tramo' => $str('TRAMO'),
        ];
        if ($str('FUENTE') !== '') $params['fuente'] = $str('FUENTE');
        if ($str('NOTA') !== '') $params['nota'] = $str('NOTA');

        // Banda propuesta por el mismo editor y aún sin aceptar.
        $idProp = $str('dependeDeBanda');
        if ($idProp !== '') {
            $madre = self::proposalMode($session) ? PropuestaRepo::propiaSinResolver((string) $session['user'], $idProp) : null;
            if ($madre === null || ($madre['entidad'] ?? '') !== 'banda' || ($madre['accion'] ?? '') !== 'add') {
                Http::redirect(self::conParam($volver, 'err=DEPENDENCIA_INVALIDA'), 302);
            }
            $params['idBanda'] = 0;
            $params['refs'] = ['idBanda' => (string) $madre['id']];
            $params['bandaNombre'] = (string) ($madre['datos']['NOMBRE_BREVE'] ?? '');
        }

        // Sin banda elegida el campo llega vacío, y (int) '' = 0 es «Varias
        // bandas» (ID_BANDA 0 existe): hay que distinguirlo de elegirla a propósito.
        if ($str('ID_BANDA') === '' && !isset($params['refs'])) Http::redirect(self::conParam($volver, 'err=INVALID_BANDA'), 302);

        try {
            $params = self::prepararAltaAcomp($session, $params, $volver);
            $r = self::operar($session, 'acomp.alta', $params, $volver);
        } catch (\Throwable $e) {
            error_log('[dashboard/acompanamientos/alta] ' . $e->getMessage());
            Http::redirect(self::conParam($volver, 'err=TABLA_NO_MIGRADA'), 302);
        }
        $volverReal = self::urlAcomp($slug); // aplicado en directo: la localidad ya existe
        if (($r['code'] ?? '') !== 'CREATED') Http::redirect(self::conParam($volver, 'err=' . ($r['code'] ?? 'ERROR')), 302);
        $qs = 'creados=' . ($r['creados'] ?? 0) . '&existentes=' . ($r['existentes'] ?? 0);
        if (($r['nuevos'] ?? []) !== []) $qs .= '&nomina=' . rawurlencode(implode(', ', $r['nuevos']));
        Http::redirect(self::conParam($volverReal, $qs), 302);
    }

    public static function acompanamientosAddPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcomp($slug, "err=CSRF");

        $localidad = Repo::resolverLocalidadPorSlug($slug) ?? NominaRepo::resolverLocalidadPorSlug($slug);
        $provNueva = null;
        $volver = self::urlAcomp($slug);
        if ($localidad === null) {
            // Primer contrato de una localidad nueva: el nombre correcto (con
            // tildes) solo puede venir del formulario, nunca del slug; el par
            // provincia/localidad se vuelve a validar contra el catálogo.
            [$posted, $provNueva] = self::parMunicipioPosteado('/dashboard/acompanamientos');
            if (Slug::slugify($posted) !== $slug) {
                self::volverAcomp($slug, "err=LOCALIDAD_INVALIDA");
            }
            $localidad = $posted;
            // Hasta que se acepte, la localidad sigue sin existir: se vuelve a
            // su pantalla de «localidad nueva» (ver acompanamientosAdmin).
            $volver = "/dashboard/acompanamientos/$slug?" . http_build_query(['nueva' => $posted, 'provincia' => $provNueva]);
        }

        $titularRaw = is_string($_POST['TITULAR'] ?? null) ? trim((string) $_POST['TITULAR']) : '';
        $anioInicio = (int) ($_POST['ANIO_INICIO'] ?? 0);
        $params = [
            'localidad' => $localidad,
            'provNueva' => $provNueva,
            'idBanda' => (int) ($_POST['ID_BANDA'] ?? 0),
            'hermandad' => (string) ($_POST['HERMANDAD'] ?? ''),
            'titular' => $titularRaw !== '' ? $titularRaw : null,
            'anioInicio' => $anioInicio,
            'anioFin' => trim((string) ($_POST['ANIO_FIN'] ?? '')) !== '' ? (int) $_POST['ANIO_FIN'] : $anioInicio,
            'fuente' => is_string($_POST['FUENTE'] ?? null) ? (string) $_POST['FUENTE'] : null,
            'nota' => is_string($_POST['NOTA'] ?? null) ? (string) $_POST['NOTA'] : null,
            // Localidad con nómina: se elige un paso y de él salen hermandad,
            // titular y SLUG; el texto libre queda para hermandades fuera de la nómina.
            'idPaso' => (int) ($_POST['ID_PASO'] ?? 0),
            'tramo' => (string) ($_POST['TRAMO'] ?? ''),
        ];
        // El texto libre (hermandad fuera de la nómina) es solo del admin: el
        // editor siempre elige un paso, de modo que lo que propone cuelga de la
        // nómina igual que el alta desde la ficha de banda.
        if (!self::isAdmin($session) && $params['idPaso'] <= 0) {
            self::volverAcomp($slug, "err=PASO_REQUERIDO");
        }
        try {
            // El paso tiene que ser de esta localidad: se comprueba ya, también al proponer.
            if ($params['idPaso'] > 0 && NominaRepo::pasoDeLocalidad($params['idPaso'], $localidad) === null) {
                self::volverAcomp($slug, "err=PASO_INVALIDO");
            }
            $r = self::operar($session, 'acomp.add', array_filter($params, static fn($v): bool => $v !== null), $volver);
        } catch (\Throwable $e) {
            error_log('[dashboard/acompanamientos/add] ' . $e->getMessage());
            self::volverAcomp($slug, "err=TABLA_NO_MIGRADA");
        }
        if (($r['code'] ?? '') === 'CREATED') {
            self::volverAcomp($slug, "creados=" . ($r['creados'] ?? 0) . '&existentes=' . ($r['existentes'] ?? 0));
        }
        self::volverAcomp($slug, "err=" . ($r['code'] ?? 'ERROR'));
    }

    /** Marca/desmarca una hermandad como "ida / vuelta" (bandas distintas a la ida y a la vuelta), ver 016_ida_vuelta.sql. */
    public static function acompanamientosIdaVueltaPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcomp($slug, "err=CSRF");
        $localidad = NominaRepo::resolverLocalidadPorSlug($slug);
        if ($localidad === null) self::volverAcomp($slug, "err=LOCALIDAD_INVALIDA");
        $r = self::operar($session, 'acomp.idaVuelta', [
            'localidad' => $localidad, 'idHermandad' => (int) $p['id'], 'activo' => ($_POST['activo'] ?? '') === '1',
        ], self::urlAcomp($slug));
        self::volverAcomp($slug, (($r['code'] ?? '') === 'UPDATED' ? 'saved=1' : 'err=' . ($r['code'] ?? 'ERROR')));
    }

    /** Pone ida / vuelta (o lo quita) a una línea de rango. */
    public static function acompanamientosTramoRangoPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcomp($slug, "err=CSRF");
        $localidad = NominaRepo::resolverLocalidadPorSlug($slug);
        if ($localidad === null) self::volverAcomp($slug, "err=LOCALIDAD_INVALIDA");
        $tramo = (string) ($_POST['TRAMO'] ?? '');
        $r = self::operar($session, 'acomp.tramo', [
            'localidad' => $localidad, 'ids' => self::parseContratoIds($_POST['ids'] ?? null), 'tramo' => $tramo === '' ? null : $tramo,
        ], self::urlAcomp($slug));
        self::volverAcomp($slug, (($r['code'] ?? '') === 'UPDATED' ? 'saved=1' : 'err=' . ($r['code'] ?? 'ERROR')));
    }

    /** Mueve una línea de rango (o una selección) a otro paso de la nómina, ver NominaRepo::moverContratosAPaso. */
    public static function acompanamientosMoverPasoPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcomp($slug, "err=CSRF");
        $localidad = NominaRepo::resolverLocalidadPorSlug($slug);
        if ($localidad === null) self::volverAcomp($slug, "err=LOCALIDAD_INVALIDA");
        $r = self::operar($session, 'acomp.moverPaso', [
            'localidad' => $localidad, 'ids' => self::parseContratoIds($_POST['ids'] ?? null), 'idPaso' => (int) ($_POST['ID_PASO'] ?? 0),
        ], self::urlAcomp($slug));
        if (($r['code'] ?? '') === 'MOVED') self::volverAcomp($slug, "movidos=" . ($r['movidos'] ?? 0));
        self::volverAcomp($slug, "err=" . ($r['code'] ?? 'ERROR'));
    }

    public static function acompanamientosBorrarRangoPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcomp($slug, "err=CSRF");
        $localidad = Repo::resolverLocalidadPorSlug($slug) ?? NominaRepo::resolverLocalidadPorSlug($slug) ?? $slug;
        $r = self::operar($session, 'acomp.borrar', [
            'localidad' => $localidad, 'ids' => self::parseContratoIds($_POST['ids'] ?? null),
        ], self::urlAcomp($slug));
        if (($r['code'] ?? '') === 'DELETED') self::volverAcomp($slug, "borrados=" . ($r['borrados'] ?? 0));
        self::volverAcomp($slug, "err=" . ($r['code'] ?? 'ERROR'));
    }

    public static function acompanamientosBandaRangoPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcomp($slug, "err=CSRF");
        $localidad = Repo::resolverLocalidadPorSlug($slug) ?? NominaRepo::resolverLocalidadPorSlug($slug) ?? $slug;
        $r = self::operar($session, 'acomp.banda', [
            'localidad' => $localidad, 'ids' => self::parseContratoIds($_POST['ids'] ?? null), 'idBanda' => (int) ($_POST['ID_BANDA'] ?? 0),
        ], self::urlAcomp($slug));
        if (($r['code'] ?? '') === 'UPDATED') self::volverAcomp($slug, "saved=1");
        self::volverAcomp($slug, "err=" . ($r['code'] ?? 'ERROR'));
    }

    /** Cambia los años de una línea de rango, fundiéndola con la misma banda/paso si se solapan (AdminRepo::editarAniosRango). */
    public static function acompanamientosAniosRangoPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) self::volverAcomp($slug, "err=CSRF");
        $localidad = Repo::resolverLocalidadPorSlug($slug) ?? NominaRepo::resolverLocalidadPorSlug($slug) ?? $slug;
        $anioInicio = (int) ($_POST['ANIO_INICIO'] ?? 0);
        $r = self::operar($session, 'acomp.anios', [
            'localidad' => $localidad, 'ids' => self::parseContratoIds($_POST['ids'] ?? null), 'anioInicio' => $anioInicio,
            'anioFin' => trim((string) ($_POST['ANIO_FIN'] ?? '')) !== '' ? (int) $_POST['ANIO_FIN'] : $anioInicio,
        ], self::urlAcomp($slug));
        if (($r['code'] ?? '') === 'UPDATED') {
            self::volverAcomp($slug, "anios=1&aC=" . ($r['creados'] ?? 0) . '&aF=' . ($r['fusionados'] ?? 0) . '&aB=' . ($r['borrados'] ?? 0));
        }
        self::volverAcomp($slug, "err=" . ($r['code'] ?? 'ERROR'));
    }

    /**
     * Cola de revisión de la nómina de hermandades/pasos (N-03): filas que
     * los scripts de parseo de scripts/tmp_acompanamientos/ no han sabido
     * clasificar solas — ver acompanamiento_duda (013_acompanamiento_duda.sql)
     * y docs/acompanamientos-nomina-2026.md.
     */
    public static function acompanamientoDudasAdmin(): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $pendientes = [];
        $revisadas = [];
        $notice = self::noticeFromQuery();
        try {
            $pendientes = AcompanamientoDudaRepo::pendientes();
            $revisadas = AcompanamientoDudaRepo::revisadas(50);
        } catch (\Throwable $e) {
            error_log('[dashboard/acompanamientos-dudas] ' . $e->getMessage());
            $notice = ['type' => 'error', 'msg' => 'La tabla acompanamiento_duda no existe todavía en este host — falta aplicar la migración 013_acompanamiento_duda.sql (migrate_ingest.php).'];
        }
        View::render('admin/acompanamiento_dudas', [
            'session' => $session, 'pendientes' => $pendientes, 'revisadas' => $revisadas,
            'proposalMode' => self::proposalMode($session),
            'notice' => $notice,
        ], ['title' => 'Dudas de acompañamientos — Marchas de Cristo', 'noindex' => true]);
    }

    public static function acompanamientoDudaResolverPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect('/dashboard/acompanamientos-dudas?err=CSRF', 302);
        $tipo = (string) ($_POST['TIPO'] ?? '');
        $nota = trim((string) ($_POST['NOTA'] ?? ''));
        $r = self::operar($session, 'acomp.duda.resolver', ['idDuda' => $id, 'tipo' => $tipo, 'nota' => $nota !== '' ? $nota : null], '/dashboard/acompanamientos-dudas');
        if (($r['code'] ?? '') === 'RESOLVED') Http::redirect('/dashboard/acompanamientos-dudas?resuelto=1', 302);
        Http::redirect('/dashboard/acompanamientos-dudas?err=' . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function acompanamientoDudaDescartarPost(array $p): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect('/dashboard/acompanamientos-dudas?err=CSRF', 302);
        $nota = trim((string) ($_POST['NOTA'] ?? ''));
        $r = self::operar($session, 'acomp.duda.descartar', ['idDuda' => $id, 'nota' => $nota !== '' ? $nota : null], '/dashboard/acompanamientos-dudas');
        if (($r['code'] ?? '') === 'DISCARDED') Http::redirect('/dashboard/acompanamientos-dudas?descartado=1', 302);
        Http::redirect('/dashboard/acompanamientos-dudas?err=' . ($r['code'] ?? 'ERROR'), 302);
    }

    /**
     * Bandas CCTT/AM sin enlazar de la carga de acompanamientos históricos de
     * Málaga (017_acompanamiento_pendiente.sql, ver
     * cargar_acompanamientos_malaga_blog.php). Agrupadas por el texto literal
     * de banda: se enlazan todas las filas de una banda de golpe.
     */
    public static function acompanamientosPendientesAdmin(): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        $grupos = [];
        $notice = self::noticeFromQuery();
        try {
            $grupos = AcompanamientoPendienteRepo::agrupadasPorBanda();
        } catch (\Throwable $e) {
            error_log('[dashboard/acompanamientos-pendientes] ' . $e->getMessage());
            $notice = ['type' => 'error', 'msg' => 'La tabla acompanamiento_pendiente no existe todavía en este host — falta aplicar la migración 017 (migrate_ingest.php).'];
        }
        View::render('admin/acompanamientos_pendientes', [
            'session' => $session, 'grupos' => $grupos, 'proposalMode' => self::proposalMode($session), 'notice' => $notice,
        ], ['title' => 'Bandas pendientes de acompañamientos — Marchas de Cristo', 'noindex' => true]);
    }

    public static function acompanamientosPendienteConvertirPost(): void
    {
        $session = Auth::requireCap('acompanamientos.edit');
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect('/dashboard/acompanamientos-pendientes?err=CSRF', 302);
        $bandaTexto = (string) ($_POST['BANDA_TEXTO'] ?? '');
        $idBanda = (int) ($_POST['ID_BANDA'] ?? 0);
        if ($bandaTexto === '' || $idBanda <= 0) {
            Http::redirect('/dashboard/acompanamientos-pendientes?err=DATOS_INCOMPLETOS', 302);
        }
        $r = self::operar($session, 'acomp.pendiente.convertir', ['bandaTexto' => $bandaTexto, 'idBanda' => $idBanda], '/dashboard/acompanamientos-pendientes');
        if (($r['code'] ?? '') === 'CONVERTED') {
            Http::redirect('/dashboard/acompanamientos-pendientes?convertido=' . (int) $r['creados'], 302);
        }
        Http::redirect('/dashboard/acompanamientos-pendientes?err=' . ($r['code'] ?? 'ERROR'), 302);
    }

    // ── Carga de acompañamientos de Málaga desde malagamusical.blogspot.com
    // (MalagaBlogImporter). Solo local: escribe directo en la BD maestra ──────

    private const MALAGA_BLOG_URL = '/dashboard/acompanamientos-malaga-blog';

    public static function malagaBlogAdmin(): void
    {
        $session = Auth::requireAdmin();
        $url = trim((string) ($_GET['url'] ?? ''));
        $notice = null;
        $a = null;
        if (isset($_GET['cargado'])) {
            $notice = ['type' => 'ok', 'msg' => sprintf(
                'Cargado: %d contrato(s) y %d banda(s) sin enlazar. Copia previa: %s',
                (int) ($_GET['c'] ?? 0), (int) ($_GET['p'] ?? 0), (string) ($_GET['b'] ?? '')
            )];
        } elseif (isset($_GET['mapeo'])) {
            $notice = ['type' => 'ok', 'msg' => 'Mapeo guardado en malaga_blog_mapeo.json.'];
        } elseif (isset($_GET['err'])) {
            $notice = ['type' => 'error', 'msg' => 'Error: ' . (string) $_GET['err']];
        }

        $local = Entorno::permiteEscrituraDirecta();
        if ($local && $url !== '') {
            try {
                $a = MalagaBlogImporter::analizar(Db::pdo(), $url);
            } catch (\Throwable $e) {
                $notice = ['type' => 'error', 'msg' => $e->getMessage()];
            }
        }
        View::render('admin/acompanamientos_malaga_blog', [
            'session' => $session, 'url' => $url, 'a' => $a, 'notice' => $notice, 'local' => $local,
            'hermandades' => $local ? Db::all("SELECT SLUG, NOMBRE FROM hermandad WHERE LOCALIDAD = ? ORDER BY NOMBRE", [MalagaBlogImporter::LOCALIDAD]) : [],
            'pasos' => $local ? Db::all(
                "SELECT DISTINCT p.NOMBRE FROM paso p JOIN hermandad h ON h.ID_HERMANDAD = p.ID_HERMANDAD WHERE h.LOCALIDAD = ? ORDER BY p.NOMBRE",
                [MalagaBlogImporter::LOCALIDAD]
            ) : [],
        ], ['title' => 'Acompañamientos de Málaga desde el blog — Marchas de Cristo', 'noindex' => true]);
    }

    public static function malagaBlogMapeoPost(): void
    {
        $session = Auth::requireAdmin();
        $url = trim((string) ($_POST['url'] ?? ''));
        $volver = self::MALAGA_BLOG_URL . '?url=' . rawurlencode($url);
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect($volver . '&err=CSRF', 302);
        if (!Entorno::permiteEscrituraDirecta()) Http::redirect($volver . '&err=SOLO_LOCAL', 302);
        try {
            [, $labelSlug] = MalagaBlogImporter::etiquetaDeUrl($url);
            $hermandadSlug = Slug::slugify((string) ($_POST['hermandad_slug'] ?? ''));
            $hermandadNombre = trim((string) ($_POST['hermandad_nombre'] ?? ''));
            if ($hermandadSlug === '' || $hermandadNombre === '') Http::redirect($volver . '&err=FALTA_HERMANDAD', 302);

            // Conserva las cabeceras ya mapeadas que no vienen en el formulario.
            $a = MalagaBlogImporter::analizar(Db::pdo(), $url);
            $pasos = (array) ($a['mapeo']['pasos'] ?? []);
            foreach ((array) ($_POST['pasos'] ?? []) as $p) {
                $clave = MalagaBlogImporter::claveCabecera((string) ($p['cabecera'] ?? ''));
                $tipo = (string) ($p['tipo'] ?? '');
                $nombre = trim((string) ($p['nombre'] ?? ''));
                if ($clave === '') continue;
                if ($tipo === 'descartar') {
                    $pasos[$clave] = ['descartar' => true];
                } elseif ($nombre === '') {
                    Http::redirect($volver . '&err=FALTA_NOMBRE_PASO', 302);
                } else {
                    $pasos[$clave] = ['nombre' => $nombre] + ($tipo === 'cruz' ? ['es_cruz_guia' => true] : []);
                }
            }
            MalagaBlogImporter::guardarEntradaMapeo($labelSlug, [
                'hermandad_slug' => $hermandadSlug,
                'hermandad_nombre' => $hermandadNombre,
                'pasos' => $pasos,
            ]);
        } catch (\Throwable $e) {
            Http::redirect($volver . '&err=' . rawurlencode($e->getMessage()), 302);
        }
        Http::redirect($volver . '&mapeo=1', 302);
    }

    public static function malagaBlogCargarPost(): void
    {
        $session = Auth::requireAdmin();
        $url = trim((string) ($_POST['url'] ?? ''));
        $volver = self::MALAGA_BLOG_URL . '?url=' . rawurlencode($url);
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect($volver . '&err=CSRF', 302);
        if (!Entorno::permiteEscrituraDirecta()) Http::redirect($volver . '&err=SOLO_LOCAL', 302);
        try {
            // Se recalcula aquí en vez de fiarse de lo que se vio en pantalla:
            // la BD puede haber cambiado entre "Analizar" y "Cargar".
            $a = MalagaBlogImporter::analizar(Db::pdo(), $url);
            $r = MalagaBlogImporter::aplicar(Db::pdo(), $a, (string) $GLOBALS['config']['db_path'], Db::auditUser());
            Db::logAdmin('IMPORT', 'contrato', null, [
                'fuente' => $url, 'contratos' => $r['contratos'], 'pendientes' => $r['pendientes'],
                'hermandad_creada' => $r['hermandadCreada'], 'pasos_creados' => $r['pasosCreados'], 'backup' => basename($r['backup']),
            ]);
        } catch (\Throwable $e) {
            Http::redirect($volver . '&err=' . rawurlencode($e->getMessage()), 302);
        }
        Http::redirect($volver . '&cargado=1&c=' . $r['contratos'] . '&p=' . $r['pendientes'] . '&b=' . rawurlencode(basename($r['backup'])), 302);
    }

    // ── Nómina de Semana Santa (localidad → día → hermandad → paso), base para
    // los acompañamientos — ver 015_semana_santa_dia.sql y NominaRepo ────────

    /** @return list<int> IDs enviados en orden[] (orden DOM tras arrastrar). */
    private static function postOrdenIds(): array
    {
        $raw = $_POST['orden'] ?? [];
        if (!is_array($raw)) $raw = [$raw];
        return array_values(array_filter(array_map('intval', $raw), static fn(int $n): bool => $n > 0));
    }

    public static function semanaSantaIndexAdmin(): void
    {
        $session = Auth::requireCap('nomina.edit');
        $localidades = [];
        try {
            $localidades = NominaRepo::localidades();
        } catch (\Throwable $e) {
            error_log('[dashboard/semana-santa] ' . $e->getMessage());
        }
        View::render('admin/semana_santa_index', [
            'session' => $session,
            'grupos' => self::localidadesPorProvincia($localidades),
            'proposalMode' => self::proposalMode($session),
            'notice' => self::noticeFromQuery(),
        ], ['title' => 'Semana Santa — Marchas de Cristo', 'noindex' => true]);
    }

    /**
     * Provincia → localidades; ambas en orden alfabético sin distinguir
     * tildes ("Écija" va con la E, no al final). Las que no tienen
     * provincia van en un grupo aparte (''), el último. Lo usan los índices
     * de /dashboard/semana-santa y /dashboard/acompanamientos, y "Otras
     * localidades" de /acompanamientos.
     * @param list<string> $localidades
     * @return array<string,list<string>>
     */
    public static function localidadesPorProvincia(array $localidades): array
    {
        $porProvincia = NominaRepo::provinciasDeLocalidades();
        $cmp = static fn(string $a, string $b): int => strcmp(Db::noAcc($a), Db::noAcc($b)) ?: strcmp($a, $b);
        $grupos = [];
        foreach ($localidades as $l) $grupos[$porProvincia[$l] ?? ''][] = $l;
        uksort($grupos, static fn($a, $b): int => ((string) $a === '') <=> ((string) $b === '') ?: $cmp((string) $a, (string) $b));
        foreach ($grupos as &$ls) usort($ls, $cmp);
        unset($ls);
        return $grupos;
    }

    /**
     * Par provincia/localidad del catálogo de municipios (como planDestino en
     * el alta desde la ficha de banda); el nombre bueno es el del catálogo.
     * @return array{0:string,1:string} [localidad, provincia] — redirige con err si no vale
     */
    private static function parMunicipioPosteado(string $volver): array
    {
        $provincia = trim((string) ($_POST['PROVINCIA'] ?? ''));
        $localidad = trim((string) ($_POST['LOCALIDAD'] ?? ''));
        if (!MunicipioRepo::esProvinciaValida($provincia)) Http::redirect("$volver?err=PROVINCIA_REQUERIDA", 302);
        if ($localidad === '') Http::redirect("$volver?err=LOCALIDAD_REQUERIDA", 302);
        if (MunicipioRepo::tablaDisponible()) {
            $m = MunicipioRepo::buscarPar($provincia, $localidad);
            if ($m === null) Http::redirect("$volver?err=INVALID_LOCALIDAD", 302);
            $localidad = (string) $m['NOMBRE'];
        }
        if (Slug::slugify($localidad) === '') Http::redirect("$volver?err=LOCALIDAD_INVALIDA", 302);
        return [$localidad, $provincia];
    }

    /**
     * Solo resuelve a qué localidad ir: una que ya exista (por slug, así
     * "Cádiz" del catálogo lleva a la "Cadiz" cargada) o una nueva, que viaja
     * por query con su provincia y se crea al guardar el primer día. Lo único
     * que escribe es la provincia de una localidad existente que no la tenía.
     */
    public static function semanaSantaCrearPost(): void
    {
        $session = Auth::requireCap('nomina.edit');
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect('/dashboard/semana-santa?err=CSRF', 302);
        [$localidad, $provincia] = self::parMunicipioPosteado('/dashboard/semana-santa');
        $slug = Slug::slugify($localidad);
        $existente = NominaRepo::resolverLocalidadPorSlug($slug);
        if ($existente !== null) {
            $actual = NominaRepo::provinciasDeLocalidades()[$existente] ?? null;
            // Mismo nombre en otra provincia: la clave de la nómina es solo el nombre.
            if ($actual !== null && $actual !== $provincia) Http::redirect('/dashboard/semana-santa?err=PROVINCIA_DISTINTA', 302);
            if ($actual === null) self::operar($session, 'localidad.provincia', ['localidad' => $existente, 'provincia' => $provincia], '/dashboard/semana-santa/' . $slug);
            Http::redirect('/dashboard/semana-santa/' . $slug, 302);
        }
        Http::redirect('/dashboard/semana-santa/' . $slug . '?nueva=' . rawurlencode($localidad) . '&provincia=' . rawurlencode($provincia), 302);
    }

    public static function semanaSantaAdmin(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        $notice = self::noticeFromQuery();
        $localidad = NominaRepo::resolverLocalidadPorSlug($slug);

        $esNueva = false;
        if ($localidad === null) {
            $nueva = trim((string) ($_GET['nueva'] ?? ''));
            $provNueva = trim((string) ($_GET['provincia'] ?? ''));
            // Solo se llega aquí desde semanaSantaCrearPost, que ya validó el par.
            if ($nueva !== '' && Slug::slugify($nueva) === $slug && MunicipioRepo::esProvinciaValida($provNueva)) {
                $localidad = $nueva;
                $esNueva = true;
            } else {
                Http::notFound();
            }
        }
        $provincia = $esNueva ? $provNueva : (NominaRepo::provinciasDeLocalidades()[$localidad] ?? null);

        $dias = [];
        try {
            $dias = NominaRepo::cargarLocalidad($localidad);
        } catch (\Throwable $e) {
            error_log('[dashboard/semana-santa] ' . $e->getMessage());
            $notice = ['type' => 'error', 'msg' => 'La tabla semana_santa_dia no existe todavía en este host — falta aplicar la migración 015_semana_santa_dia.sql (migrate_ingest.php).'];
        }

        View::render('admin/semana_santa', [
            'session' => $session, 'slug' => $slug, 'localidad' => $localidad, 'esNueva' => $esNueva,
            'provincia' => $provincia,
            'dias' => $dias,
            // Sin la migración 020 (manual en el host) no se ofrecen días extra ni históricos.
            'variosDias' => NominaRepo::variosDiasDisponible(),
            'proposalMode' => self::proposalMode($session),
            'altasPendientes' => self::proposalMode($session) ? self::altasNominaPendientes((string) $session['user'], $slug) : [],
            'notice' => $notice,
        ], ['title' => "Semana Santa — $localidad — Marchas de Cristo", 'noindex' => true,
            // pantalla de trabajo (≥1200px): hermandad y sus pasos en dos columnas
            'ancho' => true]);
    }

    public static function semanaSantaDiaAddPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $localidad = NominaRepo::resolverLocalidadPorSlug($slug);
        $provNueva = null;
        $volver = "/dashboard/semana-santa/$slug";
        if ($localidad === null) {
            // Localidad nueva: el par se vuelve a validar contra el catálogo.
            [$posted, $provNueva] = self::parMunicipioPosteado('/dashboard/semana-santa');
            if (Slug::slugify($posted) !== $slug) Http::redirect("/dashboard/semana-santa?err=LOCALIDAD_INVALIDA", 302);
            $localidad = $posted;
            // Hasta que se acepte, la localidad sigue sin existir: se vuelve a
            // su pantalla de «localidad nueva» (ver semanaSantaAdmin).
            $volver .= '?' . http_build_query(['nueva' => $posted, 'provincia' => $provNueva]);
        }
        $r = self::operar($session, 'nomina.dia.add', array_filter([
            'localidad' => $localidad, 'nombre' => (string) ($_POST['NOMBRE'] ?? ''), 'provNueva' => $provNueva,
        ], static fn($v): bool => $v !== null), $volver);
        if (($r['code'] ?? '') === 'CREATED') {
            Http::redirect("/dashboard/semana-santa/$slug?created=1", 302);
        }
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaDiaRenombrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.dia.rename', ['idDia' => (int) $p['idDia'], 'nombre' => (string) ($_POST['NOMBRE'] ?? '')], "/dashboard/semana-santa/$slug");
        if (in_array($r['code'] ?? '', ['CREATED', 'UPDATED'], true)) Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaDiaBorrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.dia.delete', ['idDia' => (int) $p['idDia']], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'DELETED') Http::redirect("/dashboard/semana-santa/$slug?deleted=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaDiaMoverPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $direccion = (string) ($_POST['direccion'] ?? '') === 'up' ? 'up' : 'down';
        $r = self::operar($session, 'nomina.dia.mover', ['idDia' => (int) $p['idDia'], 'direccion' => $direccion], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'REORDERED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaDiasReorderPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $localidad = NominaRepo::resolverLocalidadPorSlug($slug);
        if ($localidad === null) Http::notFound();
        $r = self::operar($session, 'nomina.dias.reorder', ['localidad' => $localidad, 'orden' => self::postOrdenIds()], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'REORDERED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHermandadAddPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $localidad = NominaRepo::resolverLocalidadPorSlug($slug);
        $volver = "/dashboard/semana-santa/$slug";
        $params = ['localidad' => $localidad, 'idDia' => (int) ($_POST['idDia'] ?? 0), 'nombre' => (string) ($_POST['NOMBRE'] ?? '')];
        // Hermandad de un día que el propio editor ha propuesto y aún no se ha
        // aceptado: el día no tiene id todavía; se guarda la referencia a esa
        // propuesta y se resuelve al aceptar (ver PropuestaRepo::resolverRefs).
        $madre = self::propuestaMadre($session, 'nomina.dia.add', $slug, $volver);
        if ($madre !== null) {
            $localidad = (string) $madre['datos']['localidad'];
            $provNueva = isset($madre['datos']['provNueva']) ? (string) $madre['datos']['provNueva'] : null;
            $params = ['localidad' => $localidad, 'idDia' => 0, 'nombre' => $params['nombre'],
                       'refs' => ['idDia' => (string) $madre['id']], 'diaNombre' => (string) ($madre['datos']['nombre'] ?? '')]
                    + ($provNueva !== null ? ['provNueva' => $provNueva] : []);
            if (NominaRepo::resolverLocalidadPorSlug($slug) === null) $volver .= '?' . http_build_query(['nueva' => $localidad, 'provincia' => $provNueva]);
        }
        if ($localidad === null) Http::notFound();
        $r = self::operar($session, 'nomina.hermandad.add', $params, $volver);
        if (($r['code'] ?? '') === 'CREATED') Http::redirect("/dashboard/semana-santa/$slug?" . (!empty($r['diaExtra']) ? 'diaExtra=1' : 'created=1'), 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHermandadRenombrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.hermandad.rename', ['idHermandad' => (int) $p['idHermandad'], 'nombre' => (string) ($_POST['NOMBRE'] ?? '')], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'UPDATED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHermandadBorrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.hermandad.delete', ['idHermandad' => (int) $p['idHermandad']], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'DELETED') Http::redirect("/dashboard/semana-santa/$slug?deleted=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHermandadMoverDiaPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.hermandad.dia', ['idHermandad' => (int) $p['idHermandad'], 'idDia' => (int) ($_POST['idDia'] ?? 0)], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'UPDATED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHermandadMoverPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $direccion = (string) ($_POST['direccion'] ?? '') === 'up' ? 'up' : 'down';
        $idDia = (int) ($_POST['idDia'] ?? 0); // en un día extra; sin él, el principal
        $r = self::operar($session, 'nomina.hermandad.mover', ['idHermandad' => (int) $p['idHermandad'], 'direccion' => $direccion, 'idDia' => $idDia], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'REORDERED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHermandadesReorderPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.hermandades.reorder', ['idDia' => (int) $p['idDia'], 'orden' => self::postOrdenIds()], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'REORDERED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaPasoAddPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $idHermandad = (int) ($_POST['idHermandad'] ?? 0);
        $esCruzGuia = (string) ($_POST['esCruzGuia'] ?? '') === '1';
        $idDia = (int) ($_POST['idDia'] ?? 0); // alta desde la caja de un día extra
        $volver = "/dashboard/semana-santa/$slug";
        $params = ['idHermandad' => $idHermandad, 'nombre' => (string) ($_POST['NOMBRE'] ?? ''), 'esCruzGuia' => $esCruzGuia, 'idDia' => $idDia];
        // Paso de una hermandad propuesta por el mismo editor y aún pendiente.
        $madre = self::propuestaMadre($session, 'nomina.hermandad.add', $slug, $volver);
        if ($madre !== null) {
            $params = ['idHermandad' => 0, 'nombre' => $params['nombre'], 'esCruzGuia' => $esCruzGuia, 'idDia' => 0,
                       'refs' => ['idHermandad' => (string) $madre['id']],
                       'hermandadNombre' => (string) ($madre['datos']['nombre'] ?? ''), 'localidad' => (string) $madre['datos']['localidad']];
            if (NominaRepo::resolverLocalidadPorSlug($slug) === null) {
                $volver .= '?' . http_build_query(['nueva' => (string) $madre['datos']['localidad'], 'provincia' => (string) ($madre['datos']['provNueva'] ?? '')]);
            }
        }
        $r = self::operar($session, 'nomina.paso.add', $params, $volver);
        if (($r['code'] ?? '') === 'CREATED') Http::redirect("/dashboard/semana-santa/$slug?created=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaPasoRenombrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.paso.rename', ['idPaso' => (int) $p['idPaso'], 'nombre' => (string) ($_POST['NOMBRE'] ?? '')], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'UPDATED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaPasoBorrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.paso.delete', ['idPaso' => (int) $p['idPaso']], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'DELETED') Http::redirect("/dashboard/semana-santa/$slug?deleted=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaPasoMoverPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $direccion = (string) ($_POST['direccion'] ?? '') === 'up' ? 'up' : 'down';
        $r = self::operar($session, 'nomina.paso.mover', ['idPaso' => (int) $p['idPaso'], 'direccion' => $direccion], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'REORDERED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaPasosReorderPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.pasos.reorder', ['idHermandad' => (int) $p['idHermandad'], 'orden' => self::postOrdenIds()], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'REORDERED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    // Hermandad en varios días (020_hermandad_varios_dias.sql)

    public static function semanaSantaDiaExtraAddPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.diaExtra.add', ['idHermandad' => (int) $p['idHermandad'], 'idDia' => (int) ($_POST['idDia'] ?? 0)], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'CREATED') Http::redirect("/dashboard/semana-santa/$slug?created=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaDiaExtraBorrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.diaExtra.delete', ['idHermandad' => (int) $p['idHermandad'], 'idDia' => (int) $p['idDia']], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'DELETED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaDiaExtraMoverPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.diaExtra.mover', [
            'idHermandad' => (int) $p['idHermandad'], 'idDia' => (int) $p['idDia'], 'idDiaDestino' => (int) ($_POST['idDia'] ?? 0),
        ], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'UPDATED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaPasoDiaPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.paso.dia', ['idPaso' => (int) $p['idPaso'], 'idDia' => (int) ($_POST['idDia'] ?? 0)], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'UPDATED') Http::redirect("/dashboard/semana-santa/$slug?saved=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHistoricoAddPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.historico.add', [
            'idHermandad' => (int) $p['idHermandad'], 'idDia' => (int) ($_POST['idDia'] ?? 0),
            'desde' => (int) ($_POST['DESDE'] ?? 0), 'hasta' => (int) ($_POST['HASTA'] ?? 0),
        ], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'CREATED') Http::redirect("/dashboard/semana-santa/$slug?created=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    public static function semanaSantaHistoricoBorrarPost(array $p): void
    {
        $session = Auth::requireCap('nomina.edit');
        $slug = (string) $p['localidad'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/semana-santa/$slug?err=CSRF", 302);
        $r = self::operar($session, 'nomina.historico.delete', ['idHistorico' => (int) $p['idHistorico']], "/dashboard/semana-santa/$slug");
        if (($r['code'] ?? '') === 'DELETED') Http::redirect("/dashboard/semana-santa/$slug?deleted=1", 302);
        Http::redirect("/dashboard/semana-santa/$slug?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    /** Alta/edición/baja manual de los enlaces de streaming/RRSS musicales de una banda (pestaña Social). */
    public static function bandaSocialPost(array $p): void
    {
        $session = Auth::requireCap('banda.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/banda/$id?err=CSRF", 302);

        $enlaces = self::postEnlacesServicio();
        if (self::proposalMode($session)) {
            $enlaces = self::soloEnlacesCambiados($enlaces, EnlaceRepo::publicadosDe('banda', $id));
            if ($enlaces === []) Http::redirect("/dashboard/banda/$id?nochanges=1", 302);
        }
        $r = self::operar($session, 'banda.enlaces', ['idBanda' => $id, 'enlaces' => $enlaces], "/dashboard/banda/$id");
        if (($r['code'] ?? '') === 'BAD_REQUEST') Http::redirect("/dashboard/banda/$id?err=BAD_REQUEST", 302);
        Http::redirect("/dashboard/banda/$id?social=1", 302);
    }

    /**
     * Un campo por servicio (banda y disco): [{servicio, url}], url vacía = borrar.
     *
     * @return list<array{servicio:string,url:?string}>
     */
    private static function postEnlacesServicio(): array
    {
        $out = [];
        foreach (EnlaceRepo::SERVICIOS as $servicio) {
            $url = $_POST[$servicio] ?? null;
            $out[] = ['servicio' => $servicio, 'url' => is_string($url) ? $url : null];
        }
        return $out;
    }

    /**
     * En una propuesta solo viajan los enlaces que cambian: el formulario manda
     * todos, y aplicarlos todos pisaría en local los que el editor no tocó.
     *
     * @param list<array{servicio:string,url:?string}> $enlaces
     * @param array<string,string> $actuales servicio → url
     * @return list<array{servicio:string,url:?string}>
     */
    private static function soloEnlacesCambiados(array $enlaces, array $actuales): array
    {
        return array_values(array_filter($enlaces, static fn(array $e): bool => self::changed($actuales[$e['servicio']] ?? null, $e['url'])));
    }

    // ── Autocomplete de bandas (JSON, para el selector de relaciones) ────────
    public static function bandaFastSearch(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($q) < 3) { echo json_encode(['rowsReturned' => 0, 'data' => []]); return; }
        $data = Repo::bandaCandidatosPorTexto($q, 15);
        echo json_encode(['rowsReturned' => count($data), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Devuelve el estilo más frecuente (CCTT o AM) entre las marchas existentes de una banda. */
    public static function bandaEstiloSugerido(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'estilo' => null]);
            return;
        }
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) { echo json_encode(['estilo' => null]); return; }
        $row = Db::one(
            "SELECT ESTILO FROM marcha WHERE BANDA_ESTRENO = ? AND ESTILO IN ('CCTT','AM')
             GROUP BY ESTILO ORDER BY COUNT(*) DESC LIMIT 1",
            [$id]
        );
        echo json_encode(['estilo' => $row !== null ? (string) $row['ESTILO'] : null]);
    }

    /**
     * Hermandades de la nómina de Semana Santa de una localidad, para el
     * desplegable de dedicatoria del formulario de marcha. Se compara sin
     * tildes porque la nómina guarda algunas localidades sin ellas
     * («Cordoba», «Malaga») y el formulario usa el nombre del municipio.
     */
    public static function hermandadesPorLocalidad(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        $loc = trim((string) ($_GET['localidad'] ?? ''));
        if ($loc === '') { echo json_encode(['data' => []]); return; }
        $rows = Db::all(
            'SELECT NOMBRE FROM hermandad WHERE NOACC(LOCALIDAD) = ? ORDER BY NOACC(NOMBRE) ASC',
            [Db::noAcc($loc)]
        );
        echo json_encode(['data' => array_column($rows, 'NOMBRE')], JSON_UNESCAPED_UNICODE);
    }

    // ── Dedicatorias: curación de advocaciones (hubs N-01 / N-02) ────────────
    public static function dedicatoriasList(): void
    {
        $session = Auth::requireAdmin();
        $q = trim((string) ($_GET['q'] ?? ''));
        $soloPersonales = isset($_GET['personales']);
        View::render('admin/dedicatoria_list', [
            'session' => $session, 'q' => $q, 'soloPersonales' => $soloPersonales,
            'items' => Repo::dedicatoriasAdmin($q === '' ? null : $q, 300, $soloPersonales),
            'notice' => self::noticeFromQuery(),
        ], ['title' => 'Dedicatorias — curación · Marchas de Cristo', 'noindex' => true]);
    }

    public static function dedicatoriaEditForm(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (string) $p['id'];
        $dedic = Repo::fetchDedicatoriaAdmin($id);
        if ($dedic === null) Http::notFound();
        View::render('admin/dedicatoria_form', [
            'session' => $session, 'dedic' => $dedic,
            'notice' => self::noticeFromQuery(), 'error' => null,
        ], ['title' => 'Editar dedicatoria #' . $id . ' — Marchas de Cristo', 'noindex' => true]);
    }

    public static function dedicatoriaEditPost(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/dedicatoria/$id?err=CSRF", 302);
        $r = AdminRepo::renameDedicatoria(
            $id,
            (string) ($_POST['NOMBRE'] ?? ''),
            (string) ($_POST['LOCALIDAD'] ?? ''),
            is_string($_POST['PROVINCIA'] ?? null) ? (string) $_POST['PROVINCIA'] : null,
            isset($_POST['PERSONAL'])
        );
        if (($r['code'] ?? '') !== 'UPDATED') Http::redirect("/dashboard/dedicatoria/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/dedicatoria/$id?saved=1", 302);
    }

    public static function dedicatoriaAliasMovePost(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/dedicatoria/$id?err=CSRF", 302);
        $r = AdminRepo::moverAlias(
            (string) ($_POST['variante'] ?? ''),
            (string) ($_POST['localidad'] ?? ''),
            (int) ($_POST['destino'] ?? 0)
        );
        if (($r['code'] ?? '') !== 'MOVED') Http::redirect("/dashboard/dedicatoria/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
        // Si el origen quedó vacío y se eliminó, no hay ficha a la que volver.
        if (Repo::fetchDedicatoriaAdmin((string) $id) === null) Http::redirect('/dashboard/dedicatorias?moved=1', 302);
        Http::redirect("/dashboard/dedicatoria/$id?moved=1", 302);
    }

    public static function dedicatoriaAliasSplitPost(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/dedicatoria/$id?err=CSRF", 302);
        $r = AdminRepo::separarAlias((string) ($_POST['variante'] ?? ''), (string) ($_POST['localidad'] ?? ''));
        if (($r['code'] ?? '') !== 'SPLIT') Http::redirect("/dashboard/dedicatoria/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
        // Ir a la canónica recién creada para renombrarla.
        Http::redirect('/dashboard/dedicatoria/' . $r['idDedic'] . '?split=1', 302);
    }

    public static function dedicatoriaUnifyPost(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/dedicatoria/$id?err=CSRF", 302);
        $dedic = Repo::fetchDedicatoriaAdmin((string) $id);
        if ($dedic === null) Http::notFound();
        // El objetivo se pasa como índice en la lista renderizada (misma ordenación);
        // así evitamos codificar el par (variante, localidad) en el value del <select>.
        $idx = (int) ($_POST['objetivo'] ?? -1);
        if (!isset($dedic['variantes'][$idx])) Http::redirect("/dashboard/dedicatoria/$id?err=OBJETIVO_INVALIDO", 302);
        $v = $dedic['variantes'][$idx];
        $r = AdminRepo::unificarVariantes($id, (string) $v['VARIANTE'], (string) $v['LOCALIDAD']);
        if (($r['code'] ?? '') !== 'UNIFIED') Http::redirect("/dashboard/dedicatoria/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/dedicatoria/$id?unified=" . $r['marchas'], 302);
    }

    // ── Ingesta (revisión de candidatos de YouTube) ─────────────────────────
    public static function ingestaList(): void
    {
        $session = Auth::requireAdmin();
        $filters = [
            'estado' => (string) ($_GET['estado'] ?? 'pendiente'),
            'banda' => (string) ($_GET['banda'] ?? ''),
            'clasificacion' => (string) ($_GET['clasificacion'] ?? ''),
            'disco' => (string) ($_GET['disco'] ?? ''),
            'fuente' => (string) ($_GET['fuente'] ?? ''),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = IngestaRepo::listCandidatos($filters, $page);
        $backParams = array_filter($filters, static fn(string $v): bool => $v !== '');
        if ($page > 1) $backParams['page'] = $page;
        View::render('admin/ingesta_list', [
            'session' => $session, 'filters' => $filters, 'page' => $page,
            'result' => $result, 'bandas' => IngestaRepo::bandasConCandidatos($filters),
            'discos' => IngestaRepo::discosConCandidatos($filters['estado'], $filters['banda']),
            'counts' => IngestaRepo::counts(), 'backQs' => http_build_query($backParams),
            'ultimoDescarte' => IngestaRepo::ultimoDescarte(),
            'vetos' => IngestaRepo::vetosDe($result['data']),
        ], ['title' => 'Ingesta de marchas — Marchas de Cristo', 'noindex' => true,
            // tabla de trabajo: con el ancho de lectura el título y la banda se parten en cuatro líneas
            'ancho' => true]);
    }

    /** Reconstruye de forma segura la query de filtros de /dashboard/ingesta a partir de un string arbitrario
     *  (viene de ?ref= al entrar al detalle, o de un campo oculto "ref" al volver de aceptar/descartar). */
    private static function ingestaBackQuery(string $raw): string
    {
        parse_str($raw, $parsed);
        $allowed = array_intersect_key($parsed, array_flip(['estado', 'banda', 'clasificacion', 'disco', 'fuente', 'page']));
        return http_build_query($allowed);
    }

    public static function ingestaDetail(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        $cand = IngestaRepo::fetchCandidato($id);
        if ($cand === null) Http::notFound();
        $back = self::ingestaBackQuery((string) ($_GET['ref'] ?? ''));

        // Coincidencia ≥90% con un autor existente → se añade solo; el resto queda como sugerencia.
        [$autoresAuto, $autoresSugeridos] = Repo::resolverAutoresTexto((string) ($cand['P_AUTORES'] ?? ''), 0.9);

        // Estilo: manda el que propuso el descubridor (P_ESTILO) si viene; si
        // no, se deduce del resto de marchas de la banda, como hasta ahora.
        $bandaId = (int) ($cand['P_BANDA_ESTRENO'] ?? $cand['ID_BANDA'] ?? 0);
        $estiloSugerido = in_array($cand['P_ESTILO'] ?? null, ['CCTT', 'AM'], true) ? (string) $cand['P_ESTILO'] : null;
        if ($estiloSugerido === null && $bandaId > 0) {
            $eRow = Db::one(
                "SELECT ESTILO FROM marcha WHERE BANDA_ESTRENO = ? AND ESTILO IN ('CCTT','AM')
                 GROUP BY ESTILO ORDER BY COUNT(*) DESC LIMIT 1",
                [$bandaId]
            );
            $estiloSugerido = $eRow !== null ? (string) $eRow['ESTILO'] : null;
        }

        // Posibles duplicados con lo que el formulario trae de entrada (título
        // propuesto, autores resueltos solos y banda): se avisa antes de que el
        // revisor toque nada. El aviso en vivo (admin.js) cubre lo que cambie después.
        $duplicados = $cand['ESTADO'] === 'pendiente'
            ? AdminRepo::posiblesDuplicadosMarcha(
                (string) ($cand['P_TITULO'] ?: $cand['VIDEO_TITULO']),
                array_map(static fn(array $a): int => (int) $a['ID_AUTOR'], $autoresAuto),
                $bandaId > 0 ? $bandaId : null
            )
            : [];

        View::render('admin/ingesta_detail', [
            'session' => $session, 'cand' => $cand, 'back' => $back,
            'autoresAuto' => $autoresAuto, 'autoresSugeridos' => $autoresSugeridos,
            'estiloSugerido' => $estiloSugerido, 'duplicados' => $duplicados,
            'fechaDisco' => empty($cand['P_FECHA']) ? IngestaRepo::fechaDeDiscoOrigen($cand) : null,
            'notice' => self::noticeFromQuery(), 'error' => null,
        ], ['title' => 'Revisar candidato #' . $id . ' — Marchas de Cristo', 'noindex' => true]);
    }

    public static function ingestaAceptar(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        $back = self::ingestaBackQuery((string) ($_POST['ref'] ?? ''));
        $backSuffix = $back !== '' ? "&ref=$back" : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/ingesta/$id?err=CSRF$backSuffix", 302);

        $fields = [];
        foreach (AdminRepo::INSERTABLE_MARCHA as $f) $fields[$f] = $_POST[$f] ?? '';
        $ids = self::postAutoresIds();
        $guardarOrigen = isset($_POST['guardar_origen']);

        if ($ids === []) Http::redirect("/dashboard/ingesta/$id?err=AUTHORS_REQUIRED$backSuffix", 302);

        $r = AdminRepo::aceptarCandidato($id, $fields, $ids, $guardarOrigen, isset($_POST['confirmar_no_duplicado']));
        if (($r['code'] ?? '') === 'CREATED') {
            $sep = $back !== '' ? '&' : '';
            Http::redirect("/dashboard/ingesta?$back{$sep}aceptado=" . $r['marchaId'], 302);
        }
        Http::redirect("/dashboard/ingesta/$id?err=" . ($r['code'] ?? 'ERROR') . $backSuffix, 302);
    }

    public static function ingestaAsociar(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        $back = self::ingestaBackQuery((string) ($_POST['ref'] ?? ''));
        $backSuffix = $back !== '' ? "&ref=$back" : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/ingesta/$id?err=CSRF$backSuffix", 302);

        $marchaId = (int) ($_POST['marcha_id'] ?? 0);
        if ($marchaId <= 0) Http::redirect("/dashboard/ingesta/$id?err=MARCHA_REQUIRED$backSuffix", 302);

        $guardarOrigen = isset($_POST['guardar_origen']);
        $r = AdminRepo::asociarCandidato($id, $marchaId, $guardarOrigen);
        if (($r['code'] ?? '') === 'ASSOCIATED') {
            $sep = $back !== '' ? '&' : '';
            Http::redirect("/dashboard/ingesta?$back{$sep}aceptado=" . $r['marchaId'], 302);
        }
        Http::redirect("/dashboard/ingesta/$id?err=" . ($r['code'] ?? 'ERROR') . $backSuffix, 302);
    }

    public static function ingestaDescartar(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        $back = self::ingestaBackQuery((string) ($_POST['ref'] ?? ''));
        $backSuffix = $back !== '' ? "&ref=$back" : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/ingesta/$id?err=CSRF$backSuffix", 302);

        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        $r = AdminRepo::descartarCandidato($id, $motivo !== '' ? $motivo : null);
        if (($r['code'] ?? '') !== 'DISCARDED') Http::redirect("/dashboard/ingesta/$id?err=" . ($r['code'] ?? 'ERROR') . $backSuffix, 302);
        $sep = $back !== '' ? '&' : '';
        Http::redirect("/dashboard/ingesta?$back{$sep}descartado=1", 302);
    }

    /** Descarte masivo desde el listado (checkboxes + modal de confirmación), sin motivo. */
    public static function ingestaDescartarMultiple(): void
    {
        $session = Auth::requireAdmin();
        $back = self::ingestaBackQuery((string) ($_POST['ref'] ?? ''));
        $sep = $back !== '' ? '&' : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/ingesta?$back{$sep}err=CSRF", 302);

        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        $r = AdminRepo::descartarVarios($ids);
        if (($r['code'] ?? '') !== 'DISCARDED') Http::redirect("/dashboard/ingesta?$back{$sep}err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/ingesta?$back{$sep}descartados=" . $r['count'], 302);
    }

    /**
     * Deshace el último descarte (uno solo o el lote entero del descarte
     * masivo): los candidatos vuelven a "pendiente" y se levanta su veto.
     * Un solo paso — al deshacerlo, el botón desaparece del listado.
     */
    public static function ingestaDeshacerDescarte(): void
    {
        $session = Auth::requireAdmin();
        $back = self::ingestaBackQuery((string) ($_POST['ref'] ?? ''));
        $sep = $back !== '' ? '&' : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/ingesta?$back{$sep}err=CSRF", 302);

        $r = AdminRepo::deshacerUltimoDescarte();
        if (($r['code'] ?? '') !== 'UNDONE') Http::redirect("/dashboard/ingesta?$back{$sep}err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/ingesta?$back{$sep}recuperados=" . $r['count'], 302);
    }

    // ── Enlaces de streaming: curación (Spotify / Apple / Deezer) ────────────
    public static function enlaceList(): void
    {
        $session = Auth::requireAdmin();
        $filters = [
            'estado' => (string) ($_GET['estado'] ?? 'pendiente'),
            'servicio' => (string) ($_GET['servicio'] ?? ''),
            'confianza' => (string) ($_GET['confianza'] ?? ''),
            'banda' => (string) ($_GET['banda'] ?? ''),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = EnlaceRepo::listCandidatos($filters, $page);
        $backParams = array_filter($filters, static fn(string $v): bool => $v !== '');
        if ($page > 1) $backParams['page'] = $page;
        View::render('admin/enlaces_list', [
            'session' => $session, 'filters' => $filters, 'page' => $page,
            'result' => $result, 'bandas' => EnlaceRepo::bandasConCandidatos(),
            'counts' => EnlaceRepo::counts(), 'backQs' => http_build_query($backParams),
        ], ['title' => 'Enlaces de streaming — Marchas de Cristo', 'noindex' => true]);
    }

    private static function enlaceBackQuery(string $raw): string
    {
        parse_str($raw, $parsed);
        $allowed = array_intersect_key($parsed, array_flip(['estado', 'servicio', 'confianza', 'banda', 'page']));
        return http_build_query($allowed);
    }

    public static function enlaceAprobar(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        $back = self::enlaceBackQuery((string) ($_POST['ref'] ?? ''));
        $sep = $back !== '' ? '&' : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/enlaces?$back{$sep}err=CSRF", 302);

        $r = AdminRepo::aprobarEnlace($id);
        if (($r['code'] ?? '') !== 'APPROVED') Http::redirect("/dashboard/enlaces?$back{$sep}err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/enlaces?$back{$sep}aprobado=1", 302);
    }

    public static function enlaceRechazar(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (int) $p['id'];
        $back = self::enlaceBackQuery((string) ($_POST['ref'] ?? ''));
        $sep = $back !== '' ? '&' : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/enlaces?$back{$sep}err=CSRF", 302);

        $r = AdminRepo::rechazarEnlace($id);
        if (($r['code'] ?? '') !== 'REJECTED') Http::redirect("/dashboard/enlaces?$back{$sep}err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/enlaces?$back{$sep}rechazado=1", 302);
    }

    public static function enlaceRechazarMultiple(): void
    {
        $session = Auth::requireAdmin();
        $back = self::enlaceBackQuery((string) ($_POST['ref'] ?? ''));
        $sep = $back !== '' ? '&' : '';
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/enlaces?$back{$sep}err=CSRF", 302);

        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        $r = AdminRepo::rechazarEnlaces($ids);
        if (($r['code'] ?? '') !== 'REJECTED') Http::redirect("/dashboard/enlaces?$back{$sep}err=" . ($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/enlaces?$back{$sep}rechazados=" . $r['count'], 302);
    }

    // ── Autocomplete de dedicatorias (JSON, para el panel de ingesta) ────────
    public static function dedicatoriaFastSearch(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        // ?localidad (+ ?provincia): la lista entera de esa localidad, sin ?q.
        // Si no, el predictivo de ?q, con las de ?bandaLoc primero.
        $localidad = trim((string) ($_GET['localidad'] ?? ''));
        $data = $localidad !== ''
            ? Repo::dedicatoriasDeLocalidad($localidad, trim((string) ($_GET['provincia'] ?? '')))
            : Repo::searchDedicatorias(trim((string) ($_GET['q'] ?? '')), 10, trim((string) ($_GET['bandaLoc'] ?? '')));
        echo json_encode(['rowsReturned' => count($data), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ── Autocomplete de autores (JSON) ───────────────────────────────────────
    public static function autorFastSearch(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        $nombre = trim((string) ($_GET['nombre'] ?? ''));
        if (mb_strlen($nombre) < 3) { echo json_encode(['rowsReturned' => 0, 'data' => []]); return; }
        $data = Repo::autorCandidatosPorTexto($nombre, 15);
        echo json_encode(['rowsReturned' => count($data), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Localidades y provincias únicas (marcha + banda) para el autocompletado del formulario. */
    /**
     * Municipios de una provincia que casan con ?q — para el selector en
     * cascada provincia→localidad (MunicipioRepo, catálogo cerrado). Sin
     * provincia (aún no elegida en el formulario) no hay nada que sugerir:
     * la localidad depende de ella, no al revés.
     */
    public static function municipioFastSearch(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        $provincia = trim((string) ($_GET['provincia'] ?? ''));
        if ($provincia === '' || !MunicipioRepo::esProvinciaValida($provincia)) {
            echo json_encode(['rowsReturned' => 0, 'data' => []]);
            return;
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = MunicipioRepo::buscar($provincia, $q, 15);
        $data = array_map(static fn(array $r): string => (string) $r['NOMBRE'], $rows);
        echo json_encode(['rowsReturned' => count($data), 'data' => $data], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Alta de un par (provincia, localidad) nuevo en el catálogo — solo admin
     * (el editor no escribe nunca en la BD; para él, la localidad que escriba
     * viaja tal cual dentro de su propuesta y el admin la da de alta al
     * revisarla, con este mismo endpoint). JSON, pensado para fetch() desde
     * el selector del formulario, sin recargar la página.
     */
    public static function municipioAddPost(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $session = Auth::requireAdmin();
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) {
            http_response_code(403);
            echo json_encode(['code' => 'CSRF']);
            return;
        }
        $r = MunicipioRepo::crear(
            trim((string) ($_POST['provincia'] ?? '')),
            trim((string) ($_POST['nombre'] ?? ''))
        );
        if ($r['code'] !== 'CREATED') {
            http_response_code(400);
        }
        echo json_encode($r);
    }

    /**
     * Posibles duplicados de marcha para el aviso en vivo de los formularios
     * (alta/edición de marcha y aceptación de candidatos de ingesta). Criterio
     * en AdminRepo::posiblesDuplicadosMarcha(): autor común con título ≥ 80 %,
     * o misma banda de estreno (?banda=) con título ≥ 90 %.
     */
    public static function marchaCheckDuplicate(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        $titulo = trim((string) ($_GET['titulo'] ?? ''));
        $rawIds = $_GET['autorIds'] ?? [];
        $autorIds = is_array($rawIds) ? array_map('intval', $rawIds) : [(int) $rawIds];
        $autorIds = array_filter($autorIds, static fn(int $id): bool => $id > 0);
        $excludeId = isset($_GET['excludeId']) ? (int) $_GET['excludeId'] : null;
        $banda = (int) ($_GET['banda'] ?? 0);

        $hits = AdminRepo::posiblesDuplicadosMarcha($titulo, array_values($autorIds), $banda > 0 ? $banda : null, $excludeId);
        echo json_encode(['rowsReturned' => count($hits), 'data' => $hits], JSON_UNESCAPED_UNICODE);
    }

    // ── Gestión de usuarios (solo admin) ─────────────────────────────────────

    /**
     * Render del listado de usuarios. La contraseña recién generada ($nuevaClave)
     * se muestra una única vez y NUNCA viaja por la URL (no PRG en ese caso), para
     * no dejarla en el historial ni en logs de acceso.
     *
     * @param array<string,mixed> $extra
     */
    private static function renderUsuarios(array $session, array $extra = [], int $status = 200): void
    {
        if ($status !== 200) http_response_code($status);
        View::render('admin/usuarios_list', array_merge([
            'session' => $session,
            'usuarios' => UserRepo::all(),
            'roles' => Roles::ALL,
            'labels' => Roles::LABELS,
            'notice' => self::noticeFromQuery(),
            'nuevaClave' => null,
            'nuevoUsuario' => null,
            'error' => null,
        ], $extra), ['title' => 'Usuarios — Marchas de Cristo', 'noindex' => true]);
    }

    public static function usuariosList(): void
    {
        $session = Auth::requireAdmin();
        self::renderUsuarios($session);
    }

    public static function usuariosCrearPost(): void
    {
        $session = Auth::requireAdmin();
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) { self::renderUsuarios($session, ['error' => 'CSRF'], 400); return; }
        $r = UserRepo::create((string) ($_POST['usuario'] ?? ''));
        if (($r['code'] ?? '') === 'CREATED') {
            self::renderUsuarios($session, [
                'nuevoUsuario' => $r['usuario'], 'nuevaClave' => $r['clave'],
                'notice' => ['type' => 'ok', 'msg' => 'Usuario creado con rol Editor.'],
            ]);
            return;
        }
        self::renderUsuarios($session, ['error' => $r['code'] ?? 'ERROR'], 400);
    }

    public static function usuariosRolPost(array $p): void
    {
        $session = Auth::requireAdmin();
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect('/dashboard/usuarios?err=CSRF', 302);
        $r = UserRepo::changeRole((int) $p['id'], (string) ($_POST['rol'] ?? ''));
        $code = $r['code'] ?? 'ERROR';
        if ($code === 'UPDATED') Http::redirect('/dashboard/usuarios?saved=1', 302);
        if ($code === 'NO_CHANGE') Http::redirect('/dashboard/usuarios?nochanges=1', 302);
        Http::redirect('/dashboard/usuarios?err=' . $code, 302);
    }

    public static function usuariosResetPost(array $p): void
    {
        $session = Auth::requireAdmin();
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) { self::renderUsuarios($session, ['error' => 'CSRF'], 400); return; }
        $r = UserRepo::resetPassword((int) $p['id']);
        if (($r['code'] ?? '') === 'RESET') {
            self::renderUsuarios($session, [
                'nuevoUsuario' => $r['usuario'], 'nuevaClave' => $r['clave'],
                'notice' => ['type' => 'ok', 'msg' => 'Contraseña restablecida.'],
            ]);
            return;
        }
        self::renderUsuarios($session, ['error' => $r['code'] ?? 'ERROR'], 400);
    }

    // ── Propuestas de editores (revisión, solo admin) ────────────────────────

    /** Nombre breve de una banda por id (para el preview de BANDA_ESTRENO), o null. */
    private static function bandaNombre(mixed $id): ?string
    {
        $id = trim((string) $id);
        if ($id === '' || !ctype_digit($id)) return null;
        $b = Repo::fetchBandaRaw($id);
        return $b !== null ? (string) ($b['NOMBRE_BREVE'] ?? '') : null;
    }

    /** Conjunto de campos editables según entidad/acción de una propuesta. */
    private static function editableFor(string $entidad, string $accion): array
    {
        return match ($entidad) {
            'marcha' => $accion === 'add' ? AdminRepo::INSERTABLE_MARCHA : AdminRepo::EDITABLE_MARCHA,
            'autor' => AdminRepo::EDITABLE_AUTOR,
            'banda' => AdminRepo::EDITABLE_BANDA,
            default => [],
        };
    }

    /** Valores actuales en la BD local, para el diff (solo propuestas de edición). */
    /**
     * Qué cambia una propuesta de edición de ficha frente a la ficha actual.
     *   - formato 2: los campos que guardó (con su base); conflicto si el valor
     *     actual ya no es la base.
     *   - propuestas anteriores (formulario entero, sin base): los campos cuyo
     *     valor difiere del actual, todos marcados como conflicto porque no se
     *     sabe si el cambio es del editor o posterior a la propuesta.
     * En un alta no hay cambios que calcular: devuelve los campos editables.
     *
     * @param array<string,mixed>      $prop
     * @param array<string,mixed>|null $actual
     * @return array{campos:list<array{campo:string,base:?string,actual:?string,propuesto:string,conflicto:bool,sinBase:bool}>,
     *               autores:?array{base:?list<int>,actuales:list<int>,propuestos:list<int>,conflicto:bool},
     *               autoresActuales:list<int>, camposForm:list<string>, hayConflicto:bool}
     */
    private static function cambiosFicha(array $prop, ?array $actual): array
    {
        $entidad = (string) ($prop['entidad'] ?? '');
        $editable = self::editableFor($entidad, (string) ($prop['accion'] ?? ''));
        $vacio = ['campos' => [], 'autores' => null, 'autoresActuales' => [], 'camposForm' => $editable, 'hayConflicto' => false];
        if (($prop['accion'] ?? '') !== 'edit' || $actual === null) return $vacio;

        $datos = (array) ($prop['datos'] ?? []);
        $formato2 = (int) ($prop['formato'] ?? 1) >= 2;
        $base = (array) ($prop['base'] ?? []);
        $str = static fn(mixed $v): ?string => $v === null ? null : (string) $v;

        $campos = [];
        foreach ($editable as $f) {
            if (!array_key_exists($f, $datos)) continue;
            if ($formato2) {
                $conflicto = self::changed($base[$f] ?? null, $actual[$f] ?? null);
                $campos[] = ['campo' => $f, 'base' => $str($base[$f] ?? null), 'actual' => $str($actual[$f] ?? null),
                             'propuesto' => (string) ($datos[$f] ?? ''), 'conflicto' => $conflicto, 'sinBase' => false];
            } elseif (self::changed($actual[$f] ?? null, $datos[$f])) {
                $campos[] = ['campo' => $f, 'base' => null, 'actual' => $str($actual[$f] ?? null),
                             'propuesto' => (string) ($datos[$f] ?? ''), 'conflicto' => true, 'sinBase' => true];
            }
        }

        $autores = null;
        $actuales = [];
        if ($entidad === 'marcha') {
            $actuales = array_map('intval', array_column(Repo::currentAutoresForMarcha((string) $prop['target_id']), 'ID_AUTOR'));
            sort($actuales);
            $propuestos = array_map('intval', (array) ($prop['autoresIds'] ?? []));
            sort($propuestos);
            if ($propuestos !== [] && $propuestos !== $actuales) {
                $baseAut = $formato2 && isset($prop['autoresBase']) ? array_map('intval', (array) $prop['autoresBase']) : null;
                if ($baseAut !== null) sort($baseAut);
                $autores = ['base' => $baseAut, 'actuales' => $actuales, 'propuestos' => $propuestos,
                            'conflicto' => $baseAut === null || $baseAut !== $actuales];
            }
        }

        $form = array_column($campos, 'campo');
        // Localidad y provincia se eligen juntas (H::municipioFields): si cambia
        // una, el formulario lleva las dos.
        if (array_intersect($form, ['LOCALIDAD', 'PROVINCIA']) !== []) $form = array_values(array_unique([...$form, 'LOCALIDAD', 'PROVINCIA']));

        $hay = in_array(true, array_column($campos, 'conflicto'), true) || ($autores['conflicto'] ?? false);
        return ['campos' => $campos, 'autores' => $autores, 'autoresActuales' => $actuales, 'camposForm' => $form, 'hayConflicto' => $hay];
    }

    private static function propuestaActual(array $prop): ?array
    {
        if (($prop['accion'] ?? '') !== 'edit' || $prop['target_id'] === null) return null;
        $id = (string) $prop['target_id'];
        return match ($prop['entidad'] ?? '') {
            'marcha' => Repo::fetchMarchaRaw($id),
            'autor' => Repo::fetchAutorRaw($id),
            'banda' => Repo::fetchBandaRaw($id),
            default => null,
        };
    }

    public static function propuestaList(): void
    {
        $session = Auth::requireAdmin();
        View::render('admin/propuesta_list', [
            'session' => $session,
            'items' => PropuestaRepo::pendientes(),
            'notice' => self::noticeFromQuery(),
        ], ['title' => 'Propuestas de editores — Marchas de Cristo', 'noindex' => true]);
    }

    /**
     * Para la revisión de un alta o edición de acompañamiento con destino
     * libre: qué se crea en Semana Santa SEGÚN LA BD LOCAL DE AHORA (puede
     * diferir de lo que vio el editor si entretanto se aceptó otra propuesta),
     * si el destino sigue siendo válido y los avisos de las reglas del
     * pipeline. Null para el resto de operaciones.
     *
     * @param array<string,mixed> $datos
     * @return array{acompanamiento:list<array{0:string,1:string}>, nuevos:list<string>, error:?string, avisos:list<string>}|null
     */
    private static function altaNominaDe(string $op, array $datos): ?array
    {
        if (!in_array($op, ['acomp.alta', 'banda.acomp.add', 'banda.acomp.edit'], true)) return null;
        $destino = (array) ($datos['destino'] ?? []);
        try {
            $sim = NominaRepo::simularDestino($destino);
        } catch (\Throwable $e) {
            $sim = ['code' => 'TABLA_NO_MIGRADA'];
        }
        $ok = $sim['code'] === 'OK';
        $refBanda = isset(((array) ($datos['refs'] ?? []))['idBanda']);
        $banda = $refBanda
            ? trim((string) ($datos['bandaNombre'] ?? '')) . ' (propuesta pendiente)'
            : ((string) (Db::one('SELECT NOMBRE_BREVE FROM banda WHERE ID_BANDA = ?', [(int) ($datos['idBanda'] ?? 0)])['NOMBRE_BREVE'] ?? '') ?: '#' . (int) ($datos['idBanda'] ?? 0));
        $anios = $op === 'banda.acomp.edit'
            ? (string) (int) ($datos['anio'] ?? 0)
            : (static fn(int $a, int $b): string => $b > $a ? "{$a}–{$b}" : (string) $a)((int) ($datos['anioInicio'] ?? 0), (int) ($datos['anioFin'] ?? 0));
        $txt = static fn(string $k): string => trim((string) ($destino[$k] ?? ''));
        $filas = [
            ['Banda', $banda],
            ['Localidad', $ok ? (string) $sim['localidad'] : $txt('localidad')],
            ['Día', $ok ? (string) ($sim['dia'] ?? '') : $txt('dia')],
            ['Hermandad', $ok ? (string) $sim['hermandad'] : $txt('hermandad')],
            ['Paso', $ok ? (string) ($sim['paso'] ?? '') : $txt('paso')],
            ['Años', $anios],
        ];
        if (trim((string) ($datos['tramo'] ?? '')) !== '') $filas[] = ['Tramo', (string) $datos['tramo']];
        if (trim((string) ($datos['fuente'] ?? '')) !== '') $filas[] = ['Fuente', (string) $datos['fuente']];
        if (trim((string) ($datos['nota'] ?? '')) !== '') $filas[] = ['Nota', (string) $datos['nota']];

        $avisos = [];
        $dia = $ok ? (string) ($sim['dia'] ?? '') : $txt('dia');
        if ($dia !== '' && NominaRepo::diaFueraDeRango($dia)) {
            $avisos[] = "El día «{$dia}» no está entre Viernes de Dolores y Domingo de Resurrección (o no se reconoce su nombre).";
        }
        if (NominaRepo::esPasoDeVirgen($txt('paso'))) $avisos[] = 'El paso parece de Virgen: esos acompañamientos no se registran.';
        return [
            'acompanamiento' => $filas,
            'nuevos' => $ok ? array_values((array) ($sim['nuevos'] ?? [])) : [],
            'error' => $ok ? null : (string) $sim['code'],
            'avisos' => $avisos,
        ];
    }

    public static function propuestaDetail(array $p): void
    {
        $session = Auth::requireAdmin();
        $prop = PropuestaRepo::fetchPendiente((string) $p['id']);
        if ($prop === null) Http::notFound();
        if (PropuestaRepo::esOperacion($prop)) {
            $op = (string) ($prop['accion'] ?? '');
            View::render('admin/propuesta_operacion', [
                'session' => $session, 'prop' => $prop,
                'seccionLabel' => PropuestaOps::seccion($op),
                'contexto' => PropuestaOps::contexto($op, (array) ($prop['datos'] ?? [])),
                'adjuntos' => array_keys(PropuestaRepo::adjuntosDe($prop)),
                // Propuestas de las que cuelga (alta sobre un día u hermandad aún sin aceptar).
                'dependencias' => array_map(
                    static fn(string $idMadre): array => ['id' => $idMadre] + PropuestaRepo::estadoDe($idMadre),
                    array_values(array_map('strval', (array) ($prop['datos']['refs'] ?? [])))
                ),
                // Operaciones sobre acompañamientos existentes: ¿siguen las filas como al proponer?
                'filasCambiadas' => !PropuestaOps::fotoVigente((string) ($prop['accion'] ?? ''), (array) ($prop['datos'] ?? [])),
                'altaNomina' => self::altaNominaDe($op, (array) ($prop['datos'] ?? [])),
                'notice' => self::noticeFromQuery(),
            ], ['title' => 'Revisar propuesta — Marchas de Cristo', 'noindex' => true]);
            return;
        }
        $actual = self::propuestaActual($prop);
        $cambios = self::cambiosFicha($prop, $actual);
        $esEdicion = ($prop['accion'] ?? '') === 'edit';
        // En una edición se previsualiza la ficha actual con lo propuesto encima.
        $vista = $esEdicion && $actual !== null ? array_merge($actual, (array) ($prop['datos'] ?? [])) : (array) ($prop['datos'] ?? []);
        $autoresVista = $esEdicion && $cambios['autores'] === null && ($prop['entidad'] ?? '') === 'marcha'
            ? $cambios['autoresActuales']
            : array_map('intval', (array) ($prop['autoresIds'] ?? []));
        $authors = ($prop['entidad'] ?? '') === 'marcha' ? Repo::autoresByIds($autoresVista) : [];
        View::render('admin/propuesta_detail', [
            'session' => $session, 'prop' => $prop, 'authors' => $authors,
            'actual' => $actual, 'vista' => $vista, 'cambios' => $cambios,
            'bandaNombre' => ($prop['entidad'] ?? '') === 'marcha' ? self::bandaNombre(($vista['BANDA_ESTRENO'] ?? null)) : null,
            'editable' => self::editableFor((string) ($prop['entidad'] ?? ''), (string) ($prop['accion'] ?? '')),
            'notice' => self::noticeFromQuery(), 'error' => null,
        ], ['title' => 'Revisar propuesta — Marchas de Cristo', 'noindex' => true]);
    }

    public static function propuestaAceptar(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (string) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/propuesta/$id?err=CSRF", 302);
        $prop = PropuestaRepo::fetchPendiente($id);
        if ($prop === null) Http::notFound();

        // Operación: se acepta tal cual (sin retoques, ver PropuestaOps).
        if (PropuestaRepo::esOperacion($prop)) {
            $r = PropuestaRepo::aplicar($id, (string) ($session['user'] ?? ''));
            if (!PropuestaOps::esExito($r)) Http::redirect("/dashboard/propuesta/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
            self::notifPropuesta('aceptada', $prop);
            // Disco nuevo: lo siguiente es meterle las pistas desde el enlace
            // del álbum que dejó el editor (o desde cero si no dejó ninguno).
            if (($prop['accion'] ?? '') === 'disco.add' && (int) ($r['discoId'] ?? 0) > 0) {
                $qs = array_filter(['created' => '1', 'url' => (string) ($r['urlAlbum'] ?? ''), 'err' => (string) ($r['errPortada'] ?? '')]);
                Http::redirect('/dashboard/disco/' . (int) $r['discoId'] . '/importar?' . http_build_query($qs), 302);
            }
            Http::redirect('/dashboard/propuestas?aplicada=1', 302);
        }

        // El admin puede ajustar los campos antes de aceptar (el form los reenvía).
        // En una edición solo se reenvían —y solo se escriben— los campos que la
        // propuesta cambia; si alguno ya no está como cuando se propuso, hay que
        // haberlo visto y confirmado.
        $editable = self::editableFor((string) $prop['entidad'], (string) $prop['accion']);
        if (($prop['accion'] ?? '') === 'edit') {
            $cambios = self::cambiosFicha($prop, self::propuestaActual($prop));
            if ($cambios['hayConflicto'] && ($_POST['confirmarConflictos'] ?? '') !== '1') {
                Http::redirect("/dashboard/propuesta/$id?err=CONFLICTO_SIN_CONFIRMAR", 302);
            }
            $editable = array_values(array_intersect($editable, $cambios['camposForm']));
            $overrideAutores = $cambios['autores'] !== null ? self::postAutoresIds() : [];
            if ($cambios['autores'] !== null && $overrideAutores === []) Http::redirect("/dashboard/propuesta/$id?err=AUTHORS_REQUIRED", 302);
        } else {
            $overrideAutores = ($prop['entidad'] ?? '') === 'marcha' ? self::postAutoresIds() : null;
        }
        $overrideDatos = self::postDatos($editable);

        $r = PropuestaRepo::aplicar($id, (string) ($session['user'] ?? ''), $overrideDatos, $overrideAutores);
        if (in_array($r['code'] ?? '', ['CREATED', 'UPDATED'], true)) {
            self::notifPropuesta('aceptada', $prop);
            Http::redirect('/dashboard/propuestas?aplicada=1', 302);
        }
        Http::redirect("/dashboard/propuesta/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
    }

    /**
     * Adjunto de una propuesta pendiente (la portada de un disco), para verlo
     * al revisarla. Vive fuera del docroot, así que solo se sirve por aquí.
     */
    public static function propuestaAdjunto(array $p): void
    {
        Auth::requireAdmin();
        $prop = PropuestaRepo::fetchPendiente((string) $p['id']);
        $ruta = $prop !== null ? (PropuestaRepo::adjuntosDe($prop)[(string) $p['nombre']] ?? null) : null;
        if ($ruta === null || !is_file($ruta)) Http::notFound();
        $info = @getimagesize($ruta);
        if ($info === false || $info['mime'] !== 'image/webp') Http::notFound();
        header('Content-Type: image/webp');
        header('Content-Length: ' . (string) filesize($ruta));
        header('X-Content-Type-Options: nosniff');
        Http::noStore();
        readfile($ruta);
    }

    /**
     * Lo que ha propuesto el usuario de la sesión: pendientes (aún no
     * aplicadas, se vean o no en la web) y resueltas, con el motivo si se
     * rechazaron. Para quien trabaja en modo propuesta (el editor).
     */
    public static function misPropuestas(): void
    {
        $session = Auth::requireAuth();
        $user = $session['user'];
        View::render('admin/mis_propuestas', [
            'session' => $session,
            'pendientes' => PropuestaRepo::pendientesDe($user),
            'resueltas' => PropuestaRepo::resueltasDe($user),
        ], ['title' => 'Mis propuestas — Marchas de Cristo', 'noindex' => true]);
    }

    public static function propuestaRechazar(array $p): void
    {
        $session = Auth::requireAdmin();
        $id = (string) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/propuesta/$id?err=CSRF", 302);
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        $prop = PropuestaRepo::fetchPendiente($id);
        $r = PropuestaRepo::rechazar($id, (string) ($session['user'] ?? ''), $motivo !== '' ? $motivo : null);
        if (($r['code'] ?? '') !== 'REJECTED') Http::redirect("/dashboard/propuesta/$id?err=" . ($r['code'] ?? 'ERROR'), 302);
        if ($prop !== null) self::notifPropuesta('rechazada', $prop, $motivo !== '' ? $motivo : null);
        Http::redirect('/dashboard/propuestas?rechazada=1', 302);
    }

    /**
     * Envía un email al editor que creó la propuesta notificando el resultado.
     * Es una llamada de «mejor esfuerzo»: si no hay email configurado o mail()
     * falla, se silencia el error para no interrumpir el flujo del admin.
     *
     * @param 'aceptada'|'rechazada' $accion
     * @param array<string,mixed>    $prop
     */
    private static function notifPropuesta(string $accion, array $prop, ?string $motivo = null): void
    {
        $autor = (string) ($prop['autor'] ?? '');
        $to = Mailer::editorEmail($autor);
        if ($to === '') return;

        $titulo   = PropuestaRepo::resumen($prop);
        $entidad  = PropuestaRepo::esOperacion($prop)
            ? PropuestaOps::seccion((string) ($prop['accion'] ?? ''))
            : (string) ($prop['entidad'] ?? 'entidad');
        $siteUrl  = rtrim((string) ($GLOBALS['config']['site_url'] ?? 'https://marchasdecristo.com'), '/');
        $eTitulo  = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $eEntidad = htmlspecialchars(ucfirst($entidad), ENT_QUOTES, 'UTF-8');
        $eSiteUrl = htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8');
        $pie      = '<hr style="border:0;border-top:1px solid #dce0eb;margin:1.5rem 0">'
                  . '<p style="font-size:.8rem;color:#8890a1">Marchas de Cristo · '
                  . '<a href="' . $eSiteUrl . '" style="color:#3a4d9e">' . $eSiteUrl . '</a></p>';

        if ($accion === 'aceptada') {
            $subject = "Tu propuesta de {$entidad} ha sido aceptada — Marchas de Cristo";
            $html = '<!doctype html><html lang="es"><body style="font-family:sans-serif;color:#181b24;'
                . 'max-width:38rem;margin:2rem auto;padding:0 1rem;line-height:1.55">'
                . '<p style="font-size:.8rem;color:#8890a1;font-family:monospace;margin:0 0 1rem">MARCHAS DE CRISTO</p>'
                . '<h1 style="font-size:1.3rem;border-bottom:2px solid #181b24;padding-bottom:.4rem;margin:0 0 1rem">'
                . 'Propuesta aceptada</h1>'
                . '<p>Tu propuesta <strong>«' . $eTitulo . '»</strong> (' . $eEntidad . ') '
                . 'ha sido revisada y <strong>aceptada</strong>.</p>'
                . '<p>Los cambios se verán en la web con la próxima actualización de la base de datos.</p>'
                . $pie . '</body></html>';
        } else {
            $subject = "Tu propuesta de {$entidad} no ha podido aplicarse — Marchas de Cristo";
            $motivoHtml = $motivo !== null
                ? '<p><strong>Motivo:</strong> ' . htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8') . '</p>'
                : '';
            $html = '<!doctype html><html lang="es"><body style="font-family:sans-serif;color:#181b24;'
                . 'max-width:38rem;margin:2rem auto;padding:0 1rem;line-height:1.55">'
                . '<p style="font-size:.8rem;color:#8890a1;font-family:monospace;margin:0 0 1rem">MARCHAS DE CRISTO</p>'
                . '<h1 style="font-size:1.3rem;border-bottom:2px solid #181b24;padding-bottom:.4rem;margin:0 0 1rem">'
                . 'Propuesta no aplicada</h1>'
                . '<p>Tu propuesta <strong>«' . $eTitulo . '»</strong> (' . $eEntidad . ') '
                . 'ha sido revisada y no ha podido aplicarse en este momento.</p>'
                . $motivoHtml
                . '<p>Si tienes dudas, puedes ponerte en contacto con el administrador del catálogo.</p>'
                . $pie . '</body></html>';
        }

        Mailer::send($to, $subject, $html);
    }

    // ── Discos ──────────────────────────────────────────────────────────────
    //
    // Datos, portada, pistas y streaming. En modo propuesta todo pasa por
    // PropuestaOps (operaciones disco.*); la portada se valida y normaliza al
    // proponer y viaja como adjunto de la propuesta hasta que se acepte, porque
    // escribirla es escribir en el docroot.

    public static function discoAddForm(): void
    {
        $session = Auth::requireCap('disco.add');
        self::renderDiscoAdd($session, [], null);
    }

    /** @param array<string,mixed> $session @param array<string,mixed> $disco */
    private static function renderDiscoAdd(array $session, array $disco, ?string $error): void
    {
        if ($error !== null) http_response_code(400);
        View::render('admin/disco_add', [
            'session' => $session, 'disco' => $disco, 'error' => $error,
            'proposalMode' => self::proposalMode($session),
        ], ['title' => 'Añadir disco — Marchas de Cristo', 'noindex' => true]);
    }

    public static function discoAddPost(): void
    {
        $session = Auth::requireCap('disco.add');
        $fields = [];
        foreach (AdminRepo::EDITABLE_DISCO as $f) $fields[$f] = $_POST[$f] ?? '';

        if (Media::postDesbordado()) { self::renderDiscoAdd($session, $fields, 'PORTADA_DEMASIADO_GRANDE'); return; }
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) { self::renderDiscoAdd($session, $fields, 'CSRF'); return; }

        $params = ['campos' => $fields];
        $adjuntos = [];
        if (self::proposalMode($session)) {
            if (trim((string) $fields['NOMBRE_CD']) === '') { self::renderDiscoAdd($session, $fields, 'NOMBRE_REQUERIDO'); return; }
            [$adjuntos, $errPortada] = self::portadaParaPropuesta();
            if ($errPortada !== null) { self::renderDiscoAdd($session, $fields, $errPortada); return; }
            $params += ['urlAlbum' => trim((string) ($_POST['urlAlbum'] ?? '')), 'conPortada' => $adjuntos !== []];
        }
        $r = self::operar($session, 'disco.add', $params, '/dashboard', $adjuntos);
        if (($r['code'] ?? '') !== 'CREATED') { self::renderDiscoAdd($session, $fields, $r['code'] ?? 'ERROR'); return; }

        $discoId = (int) $r['discoId'];
        // La portada se guarda DESPUÉS de crear el disco porque el nombre del
        // fichero es su ID. Si falla, el disco ya existe: se avisa en la
        // pantalla de edición en vez de deshacer el alta.
        $errPortada = null;
        if (($_FILES['portada']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $errPortada = Media::guardarPortada($_FILES['portada'], $discoId);
        }
        // Recién creado el disco, lo primero que se ofrece es importar el
        // tracklist desde el enlace del álbum: es el camino que rellena de una
        // vez las pistas, su orden y su duración. Desde ahí se puede seguir a
        // mano con un clic (la ficha del disco no cambia).
        Http::redirect("/dashboard/disco/$discoId/importar?created=1" . ($errPortada !== null ? '&err=' . rawurlencode($errPortada) : ''), 302);
    }

    public static function discoEditForm(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        self::renderDiscoForm($session, (int) $p['id']);
    }

    /** @param array<string,mixed> $session */
    private static function renderDiscoForm(array $session, int $id, ?string $error = null): void
    {
        $data = AdminRepo::discoConPistas($id);
        if ($data === null) Http::notFound();
        $err = $error ?? (isset($_GET['err']) ? (string) $_GET['err'] : null);
        if ($err !== null) http_response_code(400);
        // Pestaña activa: los POST vuelven aquí (PRG) con ?tab=… para no
        // devolver al usuario a "Datos" tras tocar pistas o enlaces.
        $tab = (string) ($_GET['tab'] ?? 'datos');
        if (!in_array($tab, ['datos', 'pistas', 'streaming'], true)) $tab = 'datos';
        View::render('admin/disco_form', [
            'session' => $session,
            'disco' => $data['disco'],
            'pistas' => $data['pistas'],
            'portada' => Media::portadaExiste($id),
            'enlaces' => EnlaceRepo::publicadosDe('disco', $id),
            'tab' => $tab,
            'error' => $err,
            'proposalMode' => self::proposalMode($session),
            // 'social' y 'ok' pueden venir juntos: al guardar los enlaces se
            // dispara la cascada automática y su resumen viaja en 'ok'.
            'notice' => isset($_GET['propuesta'])
                ? (self::noticeFromQuery()['msg'] ?? null)
                : (isset($_GET['created'])
                ? 'Disco creado.'
                : (isset($_GET['social'])
                    ? trim('Enlaces de streaming guardados. ' . (string) ($_GET['ok'] ?? ''))
                    : (isset($_GET['ok']) ? (string) $_GET['ok'] : null))),
        ], ['title' => 'Disco #' . $id . ' — Marchas de Cristo', 'noindex' => true]);
    }

    public static function discoEditPost(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        if (Media::postDesbordado()) Http::redirect("/dashboard/disco/$id?err=PORTADA_DEMASIADO_GRANDE", 302);
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/disco/$id?err=CSRF", 302);

        $fields = [];
        foreach (AdminRepo::EDITABLE_DISCO as $f) {
            if (array_key_exists($f, $_POST)) $fields[$f] = $_POST[$f];
        }
        $adjuntos = [];
        if (self::proposalMode($session)) {
            // Solo los datos que cambian (ver soloEnlacesCambiados) y la portada, si hay.
            $actual = AdminRepo::discoConPistas($id)['disco'] ?? null;
            if ($actual === null) Http::notFound();
            $actual = array_change_key_case($actual, CASE_UPPER);
            $fields = array_filter($fields, static fn(mixed $v, string $k): bool => self::changed($actual[strtoupper($k)] ?? null, $v), ARRAY_FILTER_USE_BOTH);
            [$adjuntos, $errPortada] = self::portadaParaPropuesta();
            if ($errPortada !== null) Http::redirect("/dashboard/disco/$id?err=" . rawurlencode($errPortada), 302);
            if ($fields === [] && $adjuntos === []) Http::redirect("/dashboard/disco/$id?ok=" . rawurlencode('No había cambios que guardar.'), 302);
        }
        $r = self::operar($session, 'disco.edit', ['idDisco' => $id, 'campos' => $fields, 'conPortada' => $adjuntos !== []], "/dashboard/disco/$id", $adjuntos);
        if (!in_array($r['code'] ?? '', ['UPDATED', 'INVALID_FIELDS'], true)) {
            Http::redirect("/dashboard/disco/$id?err=" . rawurlencode($r['code'] ?? 'ERROR'), 302);
        }

        if (($_FILES['portada']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $errPortada = Media::guardarPortada($_FILES['portada'], $id);
            if ($errPortada !== null) Http::redirect("/dashboard/disco/$id?err=" . rawurlencode($errPortada), 302);
        }
        Http::redirect("/dashboard/disco/$id?ok=" . rawurlencode('Cambios guardados.'), 302);
    }

    public static function discoPistaAddPost(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/disco/$id?err=CSRF&tab=pistas", 302);

        $r = self::operar($session, 'disco.pista.add', self::postPista($id), "/dashboard/disco/$id?tab=pistas");
        if (($r['code'] ?? '') !== 'CREATED') Http::redirect("/dashboard/disco/$id?tab=pistas&err=" . rawurlencode($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/disco/$id?tab=pistas&ok=" . rawurlencode('Pista añadida.'), 302);
    }

    /**
     * "mm:ss" o "h:mm:ss" -> segundos (R-02: duración por grabación, no por
     * obra). Tolerante: vacío o formato irreconocible devuelve null en vez de
     * fallar — el campo es opcional.
     */
    /**
     * Excepción de percusión de una pista concreta. Tres estados:
     *   ''  -> null : hereda el flag del disco (por defecto)
     *   '1' -> 1    : esta pista lleva intro aunque el disco no
     *   '0' -> 0    : esta pista NO lleva intro aunque el disco sí
     */
    private static function parsePercusionPista(string $s): ?int
    {
        $s = trim($s);
        if ($s === '' || $s === 'heredar') return null;
        return $s === '1' ? 1 : 0;
    }

    private static function parseDuracionMmSs(string $s): ?int
    {
        $s = trim($s);
        if ($s === '') return null;
        if (!preg_match('/^(?:(\d+):)?([0-5]?\d):([0-5]\d)$/', $s, $m)) return null;
        $h = $m[1] !== '' ? (int) $m[1] : 0;
        return $h * 3600 + (int) $m[2] * 60 + (int) $m[3];
    }

    public static function discoPistaEditPost(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/disco/$id?err=CSRF&tab=pistas", 302);

        $r = self::operar($session, 'disco.pista.edit', self::postPista($id) + ['idDm' => (int) $p['dm']], "/dashboard/disco/$id?tab=pistas");
        if (($r['code'] ?? '') !== 'UPDATED') Http::redirect("/dashboard/disco/$id?tab=pistas&err=" . rawurlencode($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/disco/$id?tab=pistas&ok=" . rawurlencode('Pista actualizada.'), 302);
    }

    /**
     * Campos de una pista (alta o edición) en la forma de las operaciones disco.pista.*.
     *
     * @return array{idDisco:int,idMarcha:int,numero:int,nDisco:int,duracion:?int,percusion:?int}
     */
    private static function postPista(int $idDisco): array
    {
        return [
            'idDisco' => $idDisco,
            'idMarcha' => (int) ($_POST['idMarcha'] ?? 0),
            'numero' => (int) ($_POST['numero'] ?? 0),
            'nDisco' => (int) ($_POST['nDisco'] ?? 1),
            'duracion' => self::parseDuracionMmSs((string) ($_POST['duracion'] ?? '')),
            'percusion' => self::parsePercusionPista((string) ($_POST['percusion'] ?? '')),
        ];
    }

    public static function discoPistaDeletePost(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/disco/$id?err=CSRF&tab=pistas", 302);

        $r = self::operar($session, 'disco.pista.delete', ['idDisco' => $id, 'idDm' => (int) $p['dm']], "/dashboard/disco/$id?tab=pistas");
        if (($r['code'] ?? '') !== 'DELETED') Http::redirect("/dashboard/disco/$id?tab=pistas&err=" . rawurlencode($r['code'] ?? 'ERROR'), 302);
        Http::redirect("/dashboard/disco/$id?tab=pistas&ok=" . rawurlencode('Pista eliminada.'), 302);
    }

    /**
     * Alta/edición/baja manual de los enlaces de streaming de un disco (álbum).
     * Mismo patrón que bandaSocialPost: un campo por servicio, vacío = borrar.
     */
    public static function discoSocialPost(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/disco/$id?err=CSRF&tab=streaming", 302);

        $enlaces = self::postEnlacesServicio();
        if (self::proposalMode($session)) {
            $enlaces = self::soloEnlacesCambiados($enlaces, EnlaceRepo::publicadosDe('disco', $id));
            if ($enlaces === []) Http::redirect("/dashboard/disco/$id?tab=streaming&ok=" . rawurlencode('No había cambios que guardar.'), 302);
        }
        // Guardar dispara la cascada: el resto de servicios del disco, los de sus
        // marchas y los de la banda. Se lanza SIEMPRE, no solo cuando cambia algo,
        // para que «Guardar enlaces» signifique siempre lo mismo — «busca lo que
        // falte» — y volver a pulsarlo sirva de reintento. Es idempotente (solo
        // escribe huecos) y Odesli va cacheado en disco. Ver EnlacesAuto y
        // PropuestaOps::discoEnlaces.
        $r = self::operar($session, 'disco.enlaces', ['idDisco' => $id, 'enlaces' => $enlaces], "/dashboard/disco/$id?tab=streaming");
        if (($r['code'] ?? '') === 'BAD_REQUEST') Http::redirect("/dashboard/disco/$id?err=BAD_REQUEST&tab=streaming", 302);
        $resumen = $r['resumen'] ?? null;
        Http::redirect("/dashboard/disco/$id?social=1&tab=streaming"
            . ($resumen !== null ? '&ok=' . rawurlencode($resumen) : ''), 302);
    }

    // ── Disco: alta asistida de pistas desde el enlace del álbum ────────────
    //
    // Flujo en tres pasos, sin estado en servidor (el plan viaja en el propio
    // formulario, que es lo que permite que funcione en un hosting compartido
    // sin sesiones de trabajo ni tablas temporales):
    //
    //   1. GET  …/importar            → pedir el enlace del álbum.
    //   2. POST …/importar            → leer el tracklist y proponer el plan.
    //   3. POST …/importar/confirmar  → escribir las pistas aprobadas.
    //
    // El alta manual (pestaña «Pistas») sigue intacta y es siempre alcanzable:
    // esto es un atajo, no un sustituto.

    public static function discoImportarForm(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        $data = AdminRepo::discoConPistas($id);
        if ($data === null) { Http::notFound(); return; }

        // El enlace que dejó el editor en su propuesta de alta (?url=, ver
        // propuestaAceptar) o, si no, el de álbum que ya tenga guardado el
        // disco: lo normal es que sea justo el que se quiere importar.
        $url = trim((string) ($_GET['url'] ?? ''));
        $enlaces = $url === '' ? EnlaceRepo::publicadosDe('disco', $id) : [];
        foreach (Tracklist::SERVICIOS as $servicio) {
            if (!empty($enlaces[$servicio])) { $url = (string) $enlaces[$servicio]; break; }
        }

        self::renderDiscoImportar($session, $data, 'url', [
            'url' => $url,
            'error' => isset($_GET['err']) ? (string) $_GET['err'] : null,
            'creado' => isset($_GET['created']),
        ]);
    }

    public static function discoImportarPost(array $p): void
    {
        // Solo analiza (lee el tracklist y lo cruza con el catálogo): no escribe.
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        $data = AdminRepo::discoConPistas($id);
        if ($data === null) { Http::notFound(); return; }

        $url = trim((string) ($_POST['url'] ?? ''));
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) {
            self::renderDiscoImportar($session, $data, 'url', ['url' => $url, 'error' => 'CSRF']);
            return;
        }

        $r = Tracklist::de($url);
        if ($r['error'] !== null) {
            self::renderDiscoImportar($session, $data, 'url', ['url' => $url, 'error' => $r['error']]);
            return;
        }

        self::renderDiscoImportar($session, $data, 'revision', [
            'url' => $url,
            'servicio' => $r['servicio'],
            'filas' => ImportadorPistas::analizar($id, $r['tracks']),
        ]);
    }

    public static function discoImportarConfirmar(array $p): void
    {
        $session = Auth::requireCap('disco.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/disco/$id/importar?err=CSRF", 302);

        $filas = [];
        $crudas = $_POST['p'] ?? [];
        if (!is_array($crudas)) $crudas = [];
        foreach ($crudas as $fila) {
            if (!is_array($fila)) continue;
            if (empty($fila['add'])) continue;                 // desmarcada: no se añade
            $idMarcha = (int) ($fila['idMarcha'] ?? 0);
            if ($idMarcha <= 0) continue;                       // sin marcha: nada que enlazar
            $seg = (int) ($fila['seg'] ?? 0);
            $filas[] = [
                'idMarcha' => $idMarcha,
                'numero' => (int) ($fila['numero'] ?? 0),
                'volumen' => (int) ($fila['volumen'] ?? 1),
                'seg' => $seg > 0 ? $seg : null,
                'percusion' => self::parsePercusionPista((string) ($fila['percusion'] ?? '')),
                'titulo' => (string) ($fila['titulo'] ?? ''),
            ];
        }

        if ($filas === []) Http::redirect("/dashboard/disco/$id?tab=pistas&err=SIN_PISTAS_MARCADAS", 302);

        // El enlace del álbum se guarda como enlace de streaming del disco: es
        // el mismo dato que pide la pestaña «Streaming» y de él viven después
        // fill_duraciones.php y la ficha pública. Solo si el usuario lo pidió.
        // Guardarlo dispara la misma cascada que la pestaña «Streaming», y aquí
        // rinde más que en ningún sitio: las pistas se acaban de crear, así que
        // sus marchas se llevan también su enlace en cada servicio. Ver
        // PropuestaOps::discoImportar.
        $r = self::operar($session, 'disco.importar', [
            'idDisco' => $id, 'filas' => $filas,
            'url' => (string) ($_POST['url'] ?? ''), 'guardarEnlace' => !empty($_POST['guardarEnlace']),
        ], "/dashboard/disco/$id?tab=pistas");
        if (($r['code'] ?? '') !== 'CREATED') Http::redirect("/dashboard/disco/$id?tab=pistas&err=" . rawurlencode($r['code'] ?? 'ERROR'), 302);
        $resumenAuto = $r['resumenAuto'] ?? null;

        $msg = $r['anadidas'] === 1 ? '1 pista añadida.' : $r['anadidas'] . ' pistas añadidas.';
        if ($r['errores'] !== []) {
            $detalle = array_map(static fn(array $e): string => $e['titulo'] . ' (' . $e['code'] . ')', $r['errores']);
            $msg .= ' No se pudieron añadir: ' . implode('; ', array_slice($detalle, 0, 5));
            if (count($detalle) > 5) $msg .= ' y ' . (count($detalle) - 5) . ' más';
            $msg .= '.';
        }
        if ($resumenAuto !== null) $msg .= ' ' . $resumenAuto;
        Http::redirect("/dashboard/disco/$id?tab=pistas&ok=" . rawurlencode($msg), 302);
    }

    /**
     * @param array<string,mixed> $session
     * @param array{disco:array<string,mixed>,pistas:list<array<string,mixed>>} $data
     * @param array<string,mixed> $extra
     */
    private static function renderDiscoImportar(array $session, array $data, string $fase, array $extra): void
    {
        if (!empty($extra['error'])) http_response_code(400);
        View::render('admin/disco_importar', array_merge([
            'session' => $session,
            'disco' => $data['disco'],
            'pistas' => $data['pistas'],
            'fase' => $fase,
            'url' => '',
            'servicio' => null,
            'filas' => [],
            'error' => null,
            'creado' => false,
            'proposalMode' => self::proposalMode($session),
        ], $extra), [
            'title' => 'Importar pistas · disco #' . (int) $data['disco']['ID_DISCO'] . ' — Marchas de Cristo',
            'noindex' => true,
            // La revisión es una tabla de trabajo con siete columnas: con el
            // ancho de lectura se recortan el buscador de marcha y el selector
            // de percusión.
            'ancho' => true,
        ]);
    }

    /**
     * Enlaces de escucha de una marcha, separados por versión.
     *
     * A diferencia de banda y disco, aquí hay DOS campos por servicio: una
     * marcha con años se interpreta hoy de forma muy distinta a como se
     * estrenó, y la ficha pública separa esas escuchas en dos pestañas (ver
     * Html::escuchar). Lo que se guarde aquí queda marcado como clasificado a
     * mano ($manual = true), para que la derivación automática por año que
     * hacen la ingesta y la cascada no lo sobrescriba después.
     *
     * Vacío = borrar ese (servicio, versión), igual que en disco y banda.
     */
    public static function marchaSocialPost(array $p): void
    {
        $session = Auth::requireCap('marcha.edit');
        $id = (int) $p['id'];
        if (!Auth::checkCsrf($_POST['_csrf'] ?? null, $session)) Http::redirect("/dashboard/marcha/$id?err=CSRF", 302);

        $enlaces = [];
        foreach (EnlaceRepo::VERSIONES as $version) {
            foreach (EnlaceRepo::SERVICIOS as $servicio) {
                $campo = $version . '_' . $servicio;
                $url = $_POST[$campo] ?? null;
                $anioRaw = trim((string) ($_POST[$campo . '_anio'] ?? ''));
                $enlaces[] = [
                    'version' => $version, 'servicio' => $servicio,
                    'url' => is_string($url) ? $url : null, 'anio' => ctype_digit($anioRaw) ? (int) $anioRaw : null,
                ];
            }
        }
        if (self::proposalMode($session)) {
            // Solo lo que cambia (enlace o año), ver soloEnlacesCambiados.
            $actual = EnlaceRepo::detalleDe('marcha', $id);
            $enlaces = array_values(array_filter($enlaces, static function (array $e) use ($actual): bool {
                $fila = $actual[$e['version']][$e['servicio']] ?? null;
                return self::changed($fila['url'] ?? null, $e['url']) || self::changed($fila['anio'] ?? null, $e['anio']);
            }));
            if ($enlaces === []) Http::redirect("/dashboard/marcha/$id?nochanges=1", 302);
        }
        $r = self::operar($session, 'marcha.enlaces', ['idMarcha' => $id, 'enlaces' => $enlaces], "/dashboard/marcha/$id");
        if (($r['code'] ?? '') === 'BAD_REQUEST') Http::redirect("/dashboard/marcha/$id?err=BAD_REQUEST", 302);
        Http::redirect("/dashboard/marcha/$id?ok=" . rawurlencode('Enlaces de escucha guardados.'), 302);
    }

    /** Predictivo unificado del panel: ?tipo=marcha|autor|banda|disco &q=… → { id, label, meta, url } */
    public static function dashboardFastSearch(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        $tipo = trim((string) ($_GET['tipo'] ?? ''));
        $q    = trim((string) ($_GET['q'] ?? ''));
        if ($q === '' || (mb_strlen($q) < 3 && !ctype_digit($q))) {
            echo json_encode(['rowsReturned' => 0, 'data' => []]);
            return;
        }
        $normalize = static fn(string $tipo, array $rows): array => array_map(static function (array $r) use ($tipo): array {
            return match ($tipo) {
                'marcha' => ['id' => (int)$r['ID_MARCHA'], 'label' => (string)$r['TITULO'],
                             'meta' => implode(' · ', array_filter([(string)($r['FECHA'] ?? ''), (string)($r['AUTORES'] ?? '')])),
                             'url' => '/dashboard/marcha/' . (int)$r['ID_MARCHA']],
                'autor'  => ['id' => (int)$r['ID_AUTOR'], 'label' => (string)$r['NOMBRE_COMPLETO'],
                             'meta' => null, 'url' => '/dashboard/autor/' . (int)$r['ID_AUTOR']],
                'banda'  => ['id' => (int)$r['ID_BANDA'], 'label' => (string)$r['NOMBRE_BREVE'],
                             'meta' => (string)($r['LOCALIDAD'] ?? ''), 'url' => '/dashboard/banda/' . (int)$r['ID_BANDA']],
                'disco'  => ['id' => (int)$r['ID_DISCO'], 'label' => (string)$r['NOMBRE_CD'],
                             'meta' => implode(' · ', array_filter([(string)($r['FECHA_CD'] ?? ''), (int)$r['PISTAS'] > 0 ? (int)$r['PISTAS'] . ' pistas' : ''])),
                             'url' => '/dashboard/disco/' . (int)$r['ID_DISCO']],
                default  => [],
            };
        }, $rows);

        // Para autor y banda añadimos búsqueda por ID exacto antes del texto,
        // igual que ya hacen marchaCandidatosPorTexto y discoCandidatosPorTexto.
        $data = match ($tipo) {
            'marcha' => $normalize('marcha', AdminRepo::marchaCandidatosPorTexto($q, 15)),
            'autor'  => (static function () use ($q, $normalize): array {
                $out = [];
                if (ctype_digit($q)) {
                    $r = Db::one('SELECT ID_AUTOR, (NOMBRE || \' \' || APELLIDOS) AS NOMBRE_COMPLETO FROM autor WHERE ID_AUTOR = ?', [(int)$q]);
                    if ($r !== null) $out[] = $r;
                }
                $vistos = array_column($out, 'ID_AUTOR');
                foreach (Repo::autorCandidatosPorTexto($q, 15) as $r) {
                    if (!in_array($r['ID_AUTOR'], $vistos, true)) $out[] = $r;
                }
                return $normalize('autor', array_slice($out, 0, 15));
            })(),
            'banda'  => (static function () use ($q, $normalize): array {
                $out = [];
                if (ctype_digit($q)) {
                    $r = Db::one('SELECT ID_BANDA, NOMBRE_BREVE, LOCALIDAD FROM banda WHERE ID_BANDA = ?', [(int)$q]);
                    if ($r !== null) $out[] = $r;
                }
                $vistos = array_column($out, 'ID_BANDA');
                foreach (Repo::bandaCandidatosPorTexto($q, 15) as $r) {
                    if (!in_array($r['ID_BANDA'], $vistos, true)) $out[] = $r;
                }
                return $normalize('banda', array_slice($out, 0, 15));
            })(),
            'disco'  => (static function () use ($q, $normalize): array {
                $session = Auth::currentSession();
                if ($session === null || !Roles::has($session['rol'], 'disco.edit')) return [];
                return $normalize('disco', AdminRepo::discoCandidatosPorTexto($q, 15));
            })(),
            default  => [],
        };
        echo json_encode(['rowsReturned' => count($data), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Marchas que casan con ?q (ID exacto o trozos del título), para el buscador de pistas. */
    public static function marchaFastSearch(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (Auth::currentSession() === null) {
            http_response_code(401);
            echo json_encode(['code' => 'AUTH_REQUIRED', 'data' => []]);
            return;
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        // Con dos caracteres ya basta si son un ID ("7"); para texto se pide más.
        if ($q === '' || (mb_strlen($q) < 3 && !ctype_digit($q))) {
            echo json_encode(['rowsReturned' => 0, 'data' => []]);
            return;
        }
        $data = AdminRepo::marchaCandidatosPorTexto($q, 15);
        echo json_encode(['rowsReturned' => count($data), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
