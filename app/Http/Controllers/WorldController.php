<?php

namespace App\Http\Controllers;

use App\Services\Minecraft\WorldScanner;
use Illuminate\Http\Request;

class WorldController extends Controller
{
    public function index(WorldScanner $scanner)
    {
        $worlds = $scanner->scan();

        return view('worlds.index', compact('worlds'));
    }

    public function icon(Request $request, WorldScanner $scanner)
    {
        foreach ($scanner->scan() as $world) {
            if ($world['name'] === $request->query('world')) {

                $icon = $world['path'] . '/icon.png';

                abort_unless(is_file($icon), 404);

                return response()->file($icon, [
                    'Content-Type' => 'image/png',
                ]);
            }
        }

        abort(404);
    }
}
