<?php

namespace App\Http\Controllers\Works;

use App\Actions\Works\CalculateTransportTotal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Works\WorkEditRequest;
use App\Http\Requests\Works\WorkIndexRequest;
use App\Http\Requests\Works\WorkShowRequest;
use App\Models\Work;
use App\ValueObjects\Price;
use Illuminate\Contracts\View\View;

class WorksController extends Controller
{
    public function index(WorkIndexRequest $request): View
    {
        return view('works.index');
    }

    public function show(WorkShowRequest $request, Work $work, CalculateTransportTotal $calculateTransportTotal): View
    {
        $work->load(['user', 'issue', 'files']);

        return view('works.show', [
            'work' => $work,
            'transportTotal' => Price::formatCents($calculateTransportTotal->handle($work)),
        ]);
    }

    public function edit(WorkEditRequest $request, Work $work): View
    {
        return view('works.edit', compact('work'));
    }
}
