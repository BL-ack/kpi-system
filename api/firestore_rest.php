<?php

declare(strict_types=1);

// Lightweight Firestore REST client — no gRPC, no kreait, pure curl + openssl.

class FirestoreIncrement
{
    public function __construct(public readonly int|float $amount) {}
}

class FirestoreRest
{
    private string $projectId;
    private string $clientEmail;
    private string $privateKey;
    private string $baseUrl;

    public function __construct(string $credentialsPath)
    {
        $creds = json_decode(file_get_contents($credentialsPath), true);
        $this->projectId  = $creds['project_id'];
        $this->clientEmail = $creds['client_email'];
        $this->privateKey  = $creds['private_key'];
        $this->baseUrl     = "https://firestore.googleapis.com/v1/projects/{$this->projectId}/databases/(default)/documents";
    }

    public function collection(string $name): CollectionRef
    {
        return new CollectionRef($this, $this->baseUrl . '/' . $name, $name);
    }

    public function collectionGroup(string $name): Query
    {
        // Stub — the one usage in subtasks.php has a fallback path
        return new Query($this, $this->baseUrl, [], [], null, true);
    }

    // ── HTTP helpers ──────────────────────────────────────────────────────────

    public function getToken(): string
    {
        static $token = null;
        static $expiry = 0;
        if ($token && time() < $expiry - 60) return $token;

        $now = time();
        $header  = $this->b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = $this->b64url(json_encode([
            'iss'   => $this->clientEmail,
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));
        $signing = $header . '.' . $payload;
        $sig = '';
        openssl_sign($signing, $sig, $this->privateKey, OPENSSL_ALGO_SHA256);
        $jwt = $signing . '.' . $this->b64url($sig);

        $resp = $this->curl('https://oauth2.googleapis.com/token', 'POST', null,
            'grant_type=' . urlencode('urn:ietf:params:oauth:grant-type:jwt-bearer') . '&assertion=' . $jwt,
            ['Content-Type: application/x-www-form-urlencoded']);
        $token = $resp['access_token'] ?? null;
        if (!$token) throw new RuntimeException('Firestore auth failed: ' . json_encode($resp));
        $expiry = $now + ($resp['expires_in'] ?? 3600);
        return $token;
    }

    private function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public function curl(string $url, string $method, ?string $token, mixed $body = null, array $extraHeaders = []): mixed
    {
        $headers = $extraHeaders;
        if ($token) $headers[] = 'Authorization: Bearer ' . $token;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        if ($body !== null) {
            if (is_array($body)) {
                $headers[] = 'Content-Type: application/json';
                $body = json_encode($body);
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) throw new RuntimeException('Firestore curl error');
        return json_decode($raw, true);
    }

    public function request(string $method, string $url, mixed $body = null): mixed
    {
        return $this->curl($url, $method, $this->getToken(), $body);
    }

    // ── Value encoding / decoding ─────────────────────────────────────────────

    public function encodeValue(mixed $v): array
    {
        if ($v === null)                               return ['nullValue' => null];
        if (is_bool($v))                               return ['booleanValue' => $v];
        if (is_int($v))                                return ['integerValue' => (string)$v];
        if (is_float($v))                              return ['doubleValue' => $v];
        if ($v instanceof DateTimeInterface)           return ['timestampValue' => $v->format(DateTimeInterface::RFC3339_EXTENDED)];
        if (is_string($v))                             return ['stringValue' => $v];
        if (is_array($v)) {
            if (array_is_list($v)) {
                return ['arrayValue' => ['values' => array_map([$this, 'encodeValue'], $v)]];
            }
            $fields = [];
            foreach ($v as $k => $fv) $fields[$k] = $this->encodeValue($fv);
            return ['mapValue' => ['fields' => $fields]];
        }
        return ['stringValue' => (string)$v];
    }

    public function decodeValue(array $v): mixed
    {
        if (array_key_exists('nullValue', $v))      return null;
        if (isset($v['booleanValue']))               return (bool)$v['booleanValue'];
        if (isset($v['integerValue']))               return (int)$v['integerValue'];
        if (isset($v['doubleValue']))                return (float)$v['doubleValue'];
        if (isset($v['timestampValue']))             return new DateTimeImmutable($v['timestampValue']);
        if (isset($v['stringValue']))                return $v['stringValue'];
        if (isset($v['arrayValue'])) {
            $vals = $v['arrayValue']['values'] ?? [];
            return array_map([$this, 'decodeValue'], $vals);
        }
        if (isset($v['mapValue'])) {
            $out = [];
            foreach ($v['mapValue']['fields'] ?? [] as $k => $fv) $out[$k] = $this->decodeValue($fv);
            return $out;
        }
        return null;
    }

    public function encodeFields(array $data): array
    {
        $fields = [];
        foreach ($data as $k => $v) $fields[$k] = $this->encodeValue($v);
        return $fields;
    }

    public function decodeFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $k => $v) $out[$k] = $this->decodeValue($v);
        return $out;
    }
}

// ── CollectionRef ─────────────────────────────────────────────────────────────

class CollectionRef
{
    public function __construct(
        private FirestoreRest $db,
        private string $url,       // full REST URL to this collection
        private string $collId,    // bare collection ID
    ) {}

    public function document(?string $id = null): DocumentRef
    {
        $id  = $id ?? bin2hex(random_bytes(10));
        $url = $this->url . '/' . rawurlencode($id);
        return new DocumentRef($this->db, $url, $id);
    }

    public function newDocument(): DocumentRef
    {
        return $this->document(bin2hex(random_bytes(10)));
    }

    public function where(string $field, string $op, mixed $value): Query
    {
        return (new Query($this->db, $this->url, [], [], null))->where($field, $op, $value);
    }

    public function orderBy(string $field, string $dir = 'ASC'): Query
    {
        return (new Query($this->db, $this->url, [], [], null))->orderBy($field, $dir);
    }

    public function limit(int $n): Query
    {
        return (new Query($this->db, $this->url, [], [], $n));
    }

    public function documents(): array
    {
        return (new Query($this->db, $this->url, [], [], null))->documents();
    }
}

// ── DocumentRef ───────────────────────────────────────────────────────────────

class DocumentRef
{
    public function __construct(
        private FirestoreRest $db,
        private string $url,
        private string $docId,
    ) {}

    public function id(): string { return $this->docId; }
    public function reference(): self { return $this; }

    public function collection(string $name): CollectionRef
    {
        return new CollectionRef($this->db, $this->url . '/' . $name, $name);
    }

    public function snapshot(): DocumentSnapshot
    {
        $resp = $this->db->request('GET', $this->url);
        return new DocumentSnapshot($this->db, $resp, $this->docId, $this);
    }

    public function set(array $data): void
    {
        $body = ['fields' => $this->db->encodeFields($data)];
        $this->db->request('PATCH', $this->url, $body);
    }

    public function update(array $updates): void
    {
        // Split into regular updates and increment transforms.
        // Dotted paths (e.g. "completion.ALI") must be expanded into a nested PHP
        // array so encodeFields produces the correct mapValue structure.
        // The original dotted strings are kept separately for the updateMask field
        // paths, which Firestore requires in dot-notation form.
        $nested     = [];   // nested array for document body
        $fieldPaths = [];   // dotted paths for updateMask
        $transforms = [];

        foreach ($updates as $u) {
            $path = $u['path'];
            $val  = $u['value'];
            if ($val instanceof FirestoreIncrement) {
                $transforms[] = [
                    'fieldPath' => $path,
                    'increment' => $this->db->encodeValue($val->amount),
                ];
            } else {
                $this->setNestedPath($nested, explode('.', $path), $val);
                $fieldPaths[] = $path;
            }
        }

        $resourceName = $this->resourceName();
        $writes = [];

        if ($nested) {
            $fields   = $this->db->encodeFields($nested);
            $writes[] = [
                'update'     => ['name' => $resourceName, 'fields' => $fields],
                'updateMask' => ['fieldPaths' => $fieldPaths],
            ];
        }

        if ($transforms) {
            $writes[] = [
                'transform' => [
                    'document'        => $resourceName,
                    'fieldTransforms' => $transforms,
                ],
            ];
        }

        if (count($writes) === 1 && isset($writes[0]['update'])) {
            // Simple PATCH for regular-only updates
            $qs = implode('&', array_map(
                fn($p) => 'updateMask.fieldPaths=' . $p,   // dots must NOT be percent-encoded
                $fieldPaths
            ));
            $resp = $this->db->request('PATCH', $this->url . '?' . $qs,
                ['fields' => $this->db->encodeFields($nested)]);
            if (isset($resp['error'])) {
                throw new \RuntimeException('Firestore PATCH error: ' . ($resp['error']['message'] ?? json_encode($resp['error'])));
            }
        } else {
            $commitUrl = preg_replace('#/documents/.*$#', '/documents:commit', $this->url);
            $resp = $this->db->request('POST', $commitUrl, ['writes' => $writes]);
            if (isset($resp['error'])) {
                throw new \RuntimeException('Firestore commit error: ' . ($resp['error']['message'] ?? json_encode($resp['error'])));
            }
        }
    }

    // Expand a dotted path into a nested array.
    // e.g. setNestedPath($arr, ['completion','ALI'], true)
    //      => $arr['completion']['ALI'] = true
    private function setNestedPath(array &$arr, array $keys, mixed $value): void
    {
        $key = array_shift($keys);
        if (empty($keys)) {
            $arr[$key] = $value;
        } else {
            if (!isset($arr[$key]) || !is_array($arr[$key])) $arr[$key] = [];
            $this->setNestedPath($arr[$key], $keys, $value);
        }
    }

    public function delete(): void
    {
        $this->db->request('DELETE', $this->url);
    }

    private function resourceName(): string
    {
        // Extract "projects/…/databases/(default)/documents/…" from full REST URL
        return preg_replace('#^https://firestore\.googleapis\.com/v1/#', '', $this->url);
    }
}

// ── DocumentSnapshot ──────────────────────────────────────────────────────────

class DocumentSnapshot
{
    private bool $exists;
    private array $decoded = [];

    public function __construct(
        private FirestoreRest $db,
        private array $raw,
        private string $docId,
        private DocumentRef $ref,
    ) {
        $this->exists  = isset($raw['fields']);
        if ($this->exists) {
            $this->decoded = $db->decodeFields($raw['fields']);
        }
    }

    public function exists(): bool { return $this->exists; }
    public function id(): string   { return $this->docId; }
    public function reference(): DocumentRef { return $this->ref; }

    public function data(): array
    {
        return $this->decoded;
    }
}

// ── Query ─────────────────────────────────────────────────────────────────────

class Query
{
    private static array $opMap = [
        '='  => 'EQUAL',
        '!=' => 'NOT_EQUAL',
        '<'  => 'LESS_THAN',
        '<=' => 'LESS_THAN_OR_EQUAL',
        '>'  => 'GREATER_THAN',
        '>=' => 'GREATER_THAN_OR_EQUAL',
        'array-contains' => 'ARRAY_CONTAINS',
    ];

    public function __construct(
        private FirestoreRest $db,
        private string $collectionUrl,  // URL of the collection (or parent doc for subcollections)
        private array $filters,
        private array $orders,
        private ?int $limitVal,
        private bool $stubEmpty = false,
    ) {}

    public function where(string $field, string $op, mixed $value): self
    {
        $clone = clone $this;
        $clone->filters[] = ['field' => $field, 'op' => $op, 'value' => $value];
        return $clone;
    }

    public function orderBy(string $field, string $dir = 'ASC'): self
    {
        $clone = clone $this;
        $clone->orders[] = ['field' => $field, 'dir' => strtoupper($dir)];
        return $clone;
    }

    public function limit(int $n): self
    {
        $clone = clone $this;
        $clone->limitVal = $n;
        return $clone;
    }

    public function documents(): array
    {
        if ($this->stubEmpty) return [];

        // The runQuery endpoint is on the parent (collection's parent doc, or the db root)
        // collectionUrl is like .../documents/tasks  — strip the last segment to get the parent
        $parts     = explode('/', $this->collectionUrl);
        $collId    = array_pop($parts);
        $parentUrl = implode('/', $parts) . ':runQuery';

        $from = [['collectionId' => $collId, 'allDescendants' => false]];

        $sq = ['from' => $from];

        if ($this->filters) {
            $filterClauses = array_map(function ($f) {
                return ['fieldFilter' => [
                    'field' => ['fieldPath' => $f['field']],
                    'op'    => self::$opMap[$f['op']] ?? 'EQUAL',
                    'value' => $this->db->encodeValue($f['value']),
                ]];
            }, $this->filters);

            $sq['where'] = count($filterClauses) === 1
                ? $filterClauses[0]
                : ['compositeFilter' => ['op' => 'AND', 'filters' => $filterClauses]];
        }

        if ($this->orders) {
            $sq['orderBy'] = array_map(fn($o) => [
                'field'     => ['fieldPath' => $o['field']],
                'direction' => $o['dir'] === 'DESC' ? 'DESCENDING' : 'ASCENDING',
            ], $this->orders);
        }

        if ($this->limitVal !== null) {
            $sq['limit'] = $this->limitVal;
        }

        $resp = $this->db->request('POST', $parentUrl, ['structuredQuery' => $sq]);

        if (isset($resp['error'])) {
            throw new RuntimeException('Firestore query error: ' . ($resp['error']['message'] ?? json_encode($resp)));
        }

        $docs = [];
        foreach ((array)$resp as $item) {
            if (!isset($item['document'])) continue;
            $doc   = $item['document'];
            $name  = $doc['name'];
            $docId = basename($name);
            $url   = 'https://firestore.googleapis.com/v1/' . $name;
            $ref   = new DocumentRef($this->db, $url, $docId);
            $docs[] = new DocumentSnapshot($this->db, $doc, $docId, $ref);
        }
        return $docs;
    }
}
