<?php

namespace Milepost\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Milepost\Milepost;
use Milepost\Models\Run;
use Milepost\Support\RunPresenter;

class RunController
{
    public function __construct(protected Milepost $milepost) {}

    public function show(Request $request, string $run): JsonResponse
    {
        $model = $this->find($run);

        abort_unless($this->milepost->authorizes($request->user(), $model, 'view'), 403);

        return $this->respond($model);
    }

    /**
     * Ask the run to stop. The work notices at its next check, so the answer is
     * 202 Accepted and the run may still be running.
     */
    public function cancel(Request $request, string $run): JsonResponse
    {
        $model = $this->find($run);

        abort_unless($this->milepost->authorizes($request->user(), $model, 'cancel'), 403);

        $model->requestCancel();

        return $this->respond($model, 202);
    }

    /**
     * Read only progress behind a signed URL. The signature is the permission.
     */
    public function signed(string $run): JsonResponse
    {
        return $this->respond($this->find($run));
    }

    protected function find(string $id): Run
    {
        return Run::query()->find($id) ?? abort(404);
    }

    protected function respond(Run $run, int $status = 200): JsonResponse
    {
        return response()
            ->json(['data' => RunPresenter::present($run)], $status)
            ->header('Cache-Control', 'no-store');
    }
}
