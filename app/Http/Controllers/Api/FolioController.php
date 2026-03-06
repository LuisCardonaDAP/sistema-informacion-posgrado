<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FolioDap;
//use App\Models\SeccionDap;
//use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class FolioController extends Controller
{
    public function store(Request $request) //Crear Folios Nuevos
    {
        $request->validate([
            'folio' => 'required|string|unique:folio_dap,folio',
            'responsable' => 'required|integer',
            'asunto' => 'required|string',
            'tipo_asunto' => 'nullable|in:Solicitar,Informar',
            'dirigido' => 'required|string',
            'fecha' => 'required|date_format:d-m-Y',
        ]);

        $user = auth()->user();

        $responsable = User::findOrFail($request->responsable);

        return FolioDap::create([
            'folio' => $request->folio,
            'id_seccion' => $responsable->id_seccion,
            'responsable' => $request->responsable,
            'asunto' => $request->asunto,
            'tipo_asunto' => $request->tipo_asunto,
            'dirigido' => $request->dirigido,
            'fecha' => Carbon::createFromFormat('d-m-Y', $request->fecha)->format('Y-m-d'),
            // 'fecha' => $fecha,//->format('Y-m-d'),
            'archivo' => null,
        ]);


        $folio->load(['responsableUsuario', 'seccion']);

        return response()->json([
            'message' => 'Folio creado exitosamente',
            'folio' => [
                'id' => $folio->id,
                'folio' => $folio->folio,
                'seccion' => $folio->seccion->nombre,
                'responsable' => $folio->responsable,
                'nombre_responsable' => $folio->responsableUsuario->name,
                'asunto' => $folio->asunto,
                'tipo_asunto' => $folio->tipo_asunto,
                'dirigido' => $folio->dirigido,
                'fecha' => Carbon::parse($folio->fecha)->format('Y-m-d'),
                'archivo' => $folio->archivo ? $folio->archivo : null
            ]
        ], 201);
    }

    public function obtenerFolios() {
        $user = auth::user();

        $query = FolioDap::with([
            'seccion',
            'responsableUsuario'
        ]);

        if(!$user->hasAnyRole(['admin'])) {
            $query->where('id_seccion', $user->id_seccion);
        }

        $folios = $query->get();

        $response = $folios->map(function ($folio) {
            return [
                'id' => $folio->id,
                'folio' => $folio->folio,
                'seccion' => $folio->seccion?->nombre,
                'responsable' => $folio->responsable,
                'nombre_responsable' => $folio->responsableUsuario?->name,
                'asunto' => $folio->asunto,
                'tipo_asunto' => $folio->tipo_asunto,
                'dirigido' => $folio->dirigido,
                'fecha' => Carbon::parse($folio->fecha)->format('Y-m-d'),//('d-m-y'),
                'archivo' => $folio->archivo
            ];
        });

        return response()->json($response);
    }

    public function subirArchivoFolio(Request $request, FolioDap $folio)
    {
        //Validar que el usuario autenticado sea el responsable para subir archivo
        /*if($folio->responsable !== auth()->user()->id_uaa){
            return response()->json([
                'message' => 'No tienes permiso para subir archivos a este folio'
            ], 403);
        }*/ //Esperar validación para esta función por parte de la jefa


        $request->validate([
            'archivo' => 'required|file|max:10240|mimes:pdf,doc,docx,jpg,jpeg,png'
        ]);

        //Eliminar archivo anterior si existe
        if($folio->archivo && Storage::disk('public')->exists($folio->archivo)) {
            Storage::disk('public')->delete($folio->archivo);
        }

        //Guardar archivo
        $extension = $request->file('archivo')->getClientOriginalExtension();
        $fileName = $folio->folio .'_'.now()->format('Ymd_his').'.'.$extension;
        $path = $request->file('archivo')->storeAs(
            'folios/'.$folio->id,
            $fileName,
            'public'
        );

        //Actualizar folio
        $folio->archivo = $path;
        $folio->save();

        return response()->json([
            'message' => 'Archivo subido correctamente',
            'archivo' => $path,
            'url' => asset('storage/' . $path)
        ]);
    }

    public function descargarArchivoFolio(FolioDap $folio) 
    {
        $user = auth()->user();

        //Validar que exista el archivo
        if(!$folio->archivo || Storage::disk('public')->exists($folio->archivo)) {
            return response()->json([
                'message' => 'El folio no tiene archivo adjunto'
            ], Response::HTTP_NOT_FOUND);
        }

        //Validar usuario como responsable
        /*if ($folio->responsable !== $user->id_uaa) {
            return response()->json([
                'message' => 'No tienes permiso para descargar este archivo'
            ], Response::HTTP_FORBIDDEN);
        }*/

        //Ruta fisica del archivo
        $filePath = storage_path('app/public' . $folio->archivo);

        //Nombre del archivo
        $extension = pathinfo($filePath, PATHINFO_EXTENSION);
        $downloadName = $folio->folio. '.' . $extension;

        //Descarga 
        return response()->download($filePath, $downloadName, [
            'Content-Type' => mime_content_type($filePath),
        ]);
    }
}
