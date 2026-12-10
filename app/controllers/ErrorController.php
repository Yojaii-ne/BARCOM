<?php
class ErrorController extends Controller
{
    public function notFound(string $path = ''): void
    {
        http_response_code(404);
        $this->view('errors/404', [
            'title' => 'Hindi mahanap — BARCOM',
            'path'  => $path,
        ], 'public');
    }

    public function serverError(): void
    {
        http_response_code(500);
        $this->view('errors/500', ['title' => 'May problema — BARCOM'], 'public');
    }
}
