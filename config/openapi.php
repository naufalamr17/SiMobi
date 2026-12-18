<?php

use Symfony\Component\HttpFoundation\Response;

$operations = [
    '/api/v2/trips/{id}/status' => ['tripStatus', 'Read your trip', []],
    '/api/v2/tickets/{id}/decisions' => ['ticketDecision', 'Decide an assigned ticket', ['decision' => 'approve', 'revision' => 1, 'remarks' => 'Verified', 'detail' => '']],
    '/api/v2/change-requests' => ['proposeChange', 'Submit a correction for your record', ['record_type' => 'employee', 'record_id' => '01942dd0-50b2-76f1-94e2-dccd55c15a56', 'revision' => 1, 'reason' => 'Office move', 'proposed' => ['poh' => 'Jakarta']]],
    '/api/v2/change-requests/{id}/decisions' => ['reviewChange', 'Review as company administrator', ['decision' => 'reject', 'reason' => 'Evidence required']],
];
$paths = [];
foreach ($operations as $path => [$id,$summary,$example]) {
    $operation = ['operationId' => $id, 'summary' => $summary];
    if (str_contains($path, '{id}')) {
        $operation['parameters'] = [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']]];
    }
    if ($example) {
        $properties = [];
        foreach ($example as $field => $value) {
            $properties[$field] = ['type' => is_array($value) ? 'object' : gettype($value)];
        }
        $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => $properties, 'required' => array_values(array_diff(array_keys($example), ['remarks', 'detail']))], 'example' => $example]]];
    }
    foreach ([$example ? 201 : 200, 401, 403, 404, 409, 419, 422, 429] as $status) {
        $operation['responses'][$status] = ['description' => Response::$statusTexts[$status] ?? 'Expired CSRF token',
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Envelope']]]];
    }
    $paths[$path][$example ? 'post' : 'get'] = $operation;
}

return ['openapi' => '3.1.0', 'info' => ['title' => 'SiMobi', 'version' => '2.0.0'], 'paths' => $paths,
    'security' => [['session' => [], 'csrf' => []]], 'components' => [
        'securitySchemes' => ['session' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => env('SESSION_COOKIE', 'simobi-session')],
            'csrf' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-CSRF-TOKEN']],
        'schemas' => ['Envelope' => ['type' => 'object', 'required' => ['success', 'message', 'data'], 'properties' => [
            'success' => ['type' => 'boolean'], 'message' => ['type' => 'string'], 'data' => ['type' => ['object', 'array', 'null']],
        ]]],
    ]];
