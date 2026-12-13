<?php
declare(strict_types=1);

/** Portada pública y la descripción que leen los agentes. No abre la base de ninguna empresa. */
final class PortadaController
{
    public function index(): void
    {
        if (self::quiereMarkdown()) {
            self::markdown();
            return;
        }
        self::cabecerasPublicas();
        view('portada');
    }

    public function avisoLegal(): void
    {
        self::cabecerasPublicas();
        view('aviso_legal');
    }

    /** Tarjeta MCP en /mcp/server-card. Solo identidad y el extremo de lectura pública. */
    public function mcpCard(): void
    {
        $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        self::cors();
        if ($metodo === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
        $cuerpo = json_encode(self::tarjeta(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $etag = '"' . sha1((string) $cuerpo) . '"';
        header('Content-Type: application/mcp-server-card+json; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');
        header('ETag: ' . $etag);
        header('X-Robots-Tag: noindex');
        header('Access-Control-Expose-Headers: ETag');
        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            http_response_code(304);
            exit;
        }
        echo $cuerpo;
    }

    /**
     * MCP de solo lectura. La única herramienta describe el sitio público.
     * No lista empresas, facturas, productores ni usuarios.
     */
    public function mcp(): void
    {
        $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        self::cors();
        header('Access-Control-Allow-Headers: Content-Type, Accept, Mcp-Protocol-Version, Mcp-Session-Id');
        if ($metodo === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
        if ($metodo === 'GET') {
            header('Allow: POST, OPTIONS');
            header('Link: <' . sitio_publico() . '.well-known/mcp/server-card.json>; rel="service-desc"; type="application/mcp-server-card+json"', false);
            http_response_code(405);
            header('Content-Type: application/json; charset=UTF-8');
            echo '{"error":"Este extremo recibe JSON-RPC por POST. La tarjeta está en /mcp/server-card."}';
            return;
        }

        $raw = file_get_contents('php://input');
        try {
            $msg = json_decode($raw === false || $raw === '' ? 'null' : $raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::rpcError(null, -32700, 'JSON inválido.');
            return;
        }
        if (!is_array($msg)) {
            self::rpcError(null, -32600, 'La petición no es un mensaje JSON-RPC.');
            return;
        }

        $id = $msg['id'] ?? null;
        $method = (string) ($msg['method'] ?? '');
        $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];
        $tieneId = array_key_exists('id', $msg);
        if (!$tieneId) {
            // Notificación, por ejemplo notifications/initialized. No lleva respuesta.
            http_response_code(202);
            return;
        }

        $result = match ($method) {
            'initialize' => [
                'protocolVersion' => self::protocolo((string) ($params['protocolVersion'] ?? '')),
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'adara-publico', 'version' => ADARA_VERSION],
                'instructions' => 'Solo describe el sitio público de ADARA ERP. No accede a empresas, facturas ni datos de productores.',
            ],
            'ping' => new stdClass(),
            'tools/list' => ['tools' => [self::herramienta()]],
            'tools/call' => self::llamar(is_array($params) ? (string) ($params['name'] ?? '') : ''),
            'server/discover' => [
                'supportedVersions' => ['2025-06-18', '2025-03-26', '2024-11-05'],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'instructions' => 'Solo describe el sitio público de ADARA ERP.',
                'serverInfo' => ['name' => 'adara-publico', 'version' => ADARA_VERSION],
            ],
            default => null,
        };
        if ($result === null) {
            self::rpcError($id, -32601, 'Método no disponible en el servidor público.');
            return;
        }
        self::rpcOk($id, $result);
    }

    /** @return array<string, mixed> */
    private static function tarjeta(): array
    {
        return [
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json',
            'name' => 'online.adarasystem/publico',
            'title' => 'ADARA ERP público',
            'description' => 'Describe el sitio público de ADARA ERP. No consulta datos de empresas.',
            'version' => ADARA_VERSION,
            'remotes' => [
                ['type' => 'streamable-http', 'url' => sitio_publico() . 'index.php?p=mcp'],
            ],
            'websiteUrl' => sitio_publico(),
        ];
    }

    /** @return array<string, mixed> */
    private static function herramienta(): array
    {
        return [
            'name' => 'describir_adara',
            'description' => 'Describe ADARA ERP, sus módulos, el contacto y cómo pedir una demo. No consulta datos de empresas.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function llamar(string $nombre): array
    {
        if ($nombre !== 'describir_adara') {
            return [
                'content' => [[
                    'type' => 'text',
                    'text' => 'La única herramienta pública es describir_adara.',
                ]],
                'isError' => true,
            ];
        }
        return [
            'content' => [[
                'type' => 'text',
                'text' => self::textoMarkdown(),
            ]],
        ];
    }

    private static function markdown(): void
    {
        header('Content-Type: text/markdown; charset=UTF-8');
        header('Vary: Accept');
        header('X-Robots-Tag: index, follow');
        header('Cache-Control: public, max-age=300');
        echo self::textoMarkdown();
    }

    private static function cabecerasPublicas(): void
    {
        $sitio = sitio_publico();
        header('Vary: Accept');
        header('X-Robots-Tag: index, follow');
        header('Cache-Control: public, max-age=300');
        header_remove('Pragma');
        header_remove('Expires');
        header(
            'Link: <' . $sitio . 'llms.txt>; rel="describedby"; type="text/plain", '
            . '<' . $sitio . 'portada.txt>; rel="alternate"; type="text/markdown", '
            . '<' . $sitio . 'sitemap.xml>; rel="sitemap"; type="application/xml", '
            . '<' . $sitio . '.well-known/ai-catalog.json>; rel="describedby"; type="application/ai-catalog+json"'
        );
    }

    private static function quiereMarkdown(): bool
    {
        if (($_GET['formato'] ?? '') === 'md') {
            return true;
        }
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        if (!str_contains($accept, 'text/markdown')) {
            return false;
        }
        $qMd = self::acceptQ($accept, 'text/markdown');
        $qHtml = self::acceptQ($accept, 'text/html');
        return $qHtml === null || $qMd > $qHtml;
    }

    private static function acceptQ(string $accept, string $tipo): ?float
    {
        foreach (explode(',', $accept) as $parte) {
            $trozos = array_map('trim', explode(';', $parte));
            if (strcasecmp($trozos[0], $tipo) !== 0) {
                continue;
            }
            foreach (array_slice($trozos, 1) as $param) {
                if (str_starts_with(strtolower($param), 'q=')) {
                    return (float) substr($param, 2);
                }
            }
            return 1.0;
        }
        return null;
    }

    private static function protocolo(string $pedido): string
    {
        return in_array($pedido, ['2025-06-18', '2025-03-26', '2024-11-05'], true)
            ? $pedido
            : '2025-06-18';
    }

    private static function cors(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    }

    private static function rpcOk(mixed $id, mixed $result): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(
            ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private static function rpcError(mixed $id, int $code, string $message): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(
            ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]],
            JSON_UNESCAPED_UNICODE
        );
    }

    private static function textoMarkdown(): string
    {
        $sitio = sitio_publico();
        return <<<MD
        # ADARA ERP

        > Sistema de gestión para queseras y centros de acopio de leche, de ADARA Enterprise Software.

        ADARA ERP reúne la operación agroindustrial, comercial y financiera en dólares y bolívares: recepción de leche, liquidación a productores, producción, facturas, nómina, transporte y gas. Funciona en la oficina y en el teléfono.

        Los datos de cada empresa son privados. Esta página no publica facturas, productores ni existencias.

        ## Módulos

        - Acopio y liquidación de leche.
        - Producción, catálogo e inventario de la quesera.
        - Facturación, cuentas por cobrar y punto de venta.
        - Nómina, préstamos y cobranzas.
        - Transporte, flota y despacho de gas.
        - Banco y una cola local para seguir cargando si se cae la red.

        ## Planes

        Cada empresa contrata su propia suscripción. No hay un precio único publicado: la cotización depende del tamaño de la operación y se pide por correo.

        ## Contacto

        - Empresa: ADARA Enterprise Software
        - Sitio: {$sitio}
        - Correo: notificaciones@adarasystem.online
        - Nosotros: {$sitio}#equipo
        - Aviso legal: {$sitio}aviso-legal.html

        MD;
    }
}
