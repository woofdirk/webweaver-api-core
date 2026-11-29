<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;
use Webweaver\Core\Libraries\Http\ApiError;
use Webweaver\Core\Libraries\Http\Locale;

/** Base for the core's and the apps' API controllers: JSON in and out, errors in the shared shape. */
abstract class ApiController extends Controller
{
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);
        Locale::apply();
    }

    /** The JSON body as an array; an empty or unreadable body gives []. */
    protected function input(): array
    {
        try {
            $data = $this->request->getJSON(true);
        } catch (\Throwable) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    protected function fail(int $status, string $code, ?array $fields = null, array $params = [], array $extra = []): ResponseInterface
    {
        return ApiError::respond($this->response, $status, $code, $fields, $params, $extra);
    }

    /** `422 invalid_field` with one message per field: [field => error code (+ params)]. */
    protected function invalid(array $fields): ResponseInterface
    {
        $messages = [];
        foreach ($fields as $field => $error) {
            [$code, $params] = is_array($error) ? $error : [$error, []];
            $messages[$field] = ApiError::message($code, $params);
        }

        return $this->fail(422, 'invalid_field', $messages);
    }

    protected function json(mixed $body, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($body);
    }

    protected function locale(): string
    {
        return $this->request->getLocale();
    }
}
