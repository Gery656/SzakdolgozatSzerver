<?php

namespace App\Http\Controllers;

use App\Models\Catalog;
use App\Models\Event;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use function Illuminate\Support\now;

class CatalogController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request,$event_id)
    {
        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        return response()->json($event->catalogs,200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, string $event_id)
    {
        Validator::make(
            [
                "event_id" => $event_id
            ],
            [
                "event_id" => "integer"
            ]
        )->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $validated = $request->validate([
            'name' => "required|string|max:30",
            'lengthInMin' => "required|integer|min:1|max:180",
            'type' => ['required',Rule::in(['code','qr','bluetooth','nfc'])],
            'isGPSNeeded' => "required|boolean",
            'bluetooth_device_id' => ['required_if:type,bluetooth',"integer",Rule::exists("bluetooth_devices",'id')->where('user_id',$request->user())],
            "latitude" => "required_if:isGPSNeeded,true|numeric|between:-90,90",
            "longitude" => "required_if:isGPSNeeded,true|numeric|between:-180,180"
            ]);


        if ($validated["type"] == "bluetooth") {

            $device = $request->user()->bluetoothDevices()->find($validated["bluetooth_device_id"]);
            if (!$device->canBeUsed()) {
                return response()->json(["errors" => ["bluetooth_device_id" => "This bluetooth device is in use."]], 422);
            }
        }
        else{
            $validated = [...$validated,"bluetooth_device_id"=>null];
        }
        // $validated["bluetooth_device_id"] = $validated["type"] == "bluetooth" ? $validated["bluetooth_device_id"] : null;
        $validated["latitude"] = $validated["isGPSNeeded"] ? $validated["latitude"] : null;
        $validated["longitude"] = $validated["isGPSNeeded"] ? $validated["longitude"] : null;

        $renderer = new ImageRenderer(
                    new RendererStyle(300,0),
                    new SvgImageBackEnd()
                );

        $writer = new Writer($renderer);

        $signUpCode = $validated["type"] == "bluetooth" ? null : Catalog::generateSignUpCode($validated['type']);
        $fileName = null;

        if ($validated["type"] == "qr") {
            $fileName = Str::uuid()->toString().'.svg';
            Storage::disk('public')->put($fileName,$writer->writeString($signUpCode));
        }

        $newCatalog = $event->catalogs()->create([
            ...$validated,
             "signUpCode" => $signUpCode,
             "qrFileName" => $fileName,
             ]);

        // $newCatalog->bluetoothDevice()->associate($device)->save();
        return response()->json( [...$newCatalog->toArray(),"qrURL" => $validated["type"] == "qr" ? Storage::url($fileName) : null],201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request,string $event_id, string $catalog_id)
    {
        Validator::make(
            [
                "event_id" => $event_id,
                "catalog_id" => $catalog_id
            ],
            [
                "event_id" => "integer",
                "catalog_id"=>"integer"
            ]
        )->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $catalog = $event->catalogs->find($catalog_id);
        if (!$catalog) {
            return response()->json(["error" => "Catalog not found"],404);
        }

        return response()->json($catalog,200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $event_id,string $catalog_id)
    {
        Validator::make(
            [
                "event_id" => $event_id,
                "catalog_id" => $catalog_id
            ],
            [
                "event_id" => "integer",
                "catalog_id"=>"integer"
            ]
        )->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $catalog = $event->catalogs->find($catalog_id);
        if (!$catalog) {
            return response()->json(["error" => "Catalog not found"],404);
        }

        if (!$catalog->isActive()) {
            return response()->json(["error" => "The catalog already finished"],403);
        }

        $validated = $request->validate([
            'name' => "string|max:30",
            'lengthInMin' => "integer|min:1|max:180",
                    // 'type' => [Rule::in(['code','qr','bluetooth','nfc'])],
            'isGPSNeeded' => "boolean",
                    // 'bluetooth_device_id' => ['required_if:type,bluetooth',"integer",Rule::exists("bluetooth_devices",'id')->where('user_id',$request->user())],
            "latitude" => "required_if:isGPSNeeded,true|numeric|between:-90,90",
            "longitude" => "required_if:isGPSNeeded,true|numeric|between:-180,180"
            ]);

                    // if (isset($validated["bluetooth_device_id"])) {
                    //     if ($validated["bluetooth_device_id"] !== $catalog->bluetooth_device_id) {
                    //         $device = $request->user()->bluetoothDevices()->find($validated["bluetooth_device_id"]);

                    //         if (!$device->canBeUsed()) {
                    //             return response()->json(["error" => "This bluetooth device is in use."],400);
                    //         }
                    //     }

                    //     if (isset($validated["type"])) {
                    //         $validated["bluetooth_device_id"] = $validated["type"] == "bluetooth" ? $validated["bluetooth_device_id"] : null;
                    //     }
                    //     else{
                    //         $validated["bluetooth_device_id"] = $catalog->type == "bluetooth" ? $validated["bluetooth_device_id"] : null;
                    //     }
                    // }

        if (isset($validated["latitude"]) && isset($validated["longitude"])) {
            if (isset($validated["isGPSNeeded"])) {
                $validated["latitude"] = $validated["isGPSNeeded"] == true ? $validated["latitude"] : null;
                $validated["longitude"] = $validated["isGPSNeeded"] == true ? $validated["longitude"] : null;
            } else {
                $validated["latitude"] = $catalog->isGPSNeeded == true ? $validated["latitude"] : null;
                $validated["longitude"] = $catalog->isGPSNeeded == true ? $validated["longitude"] : null;
            }
        }

        $catalog->name = $validated['name'] ?? $catalog->name;
        $catalog->lengthInMin = $validated['lengthInMin'] ?? $catalog->lengthInMin;
        // $catalog->type = $validated['type'] ?? $catalog->type;
        $catalog->isGPSNeeded = $validated['isGPSNeeded'] ?? $catalog->isGPSNeeded;

        // if ($catalog->type != "bluetooth") {
        //     $catalog->bluetooth_device_id = null;
        // }
        // else{
        //     $catalog->bluetooth_device_id = $validated['bluetooth_device_id'] ?? $catalog->bluetooth_device_id;
        // }

        if (!$catalog->isGPSNeeded) {
            $catalog->latitude = null;
            $catalog->longitude = null;
        }
        else{
            $catalog->latitude = $validated["latitude"] ?? $catalog->latitude;
            $catalog->longitude = $validated["longitude"] ?? $catalog->longitude;
        }

        // if ($catalog->type == "bluetooth") {
        //     $catalog->signUpCode = null;
        // }
        // else{
        //     $catalog->signUpCode = $catalog->isActive() ? $catalog->signUpCode : Catalog::generateSignUpCode($catalog->type);
        // }

        // if ($catalog->type == "qr") {
        //     if ($catalog->qrFileName !== null) {
        //         Storage::disk('public')->delete($catalog->qrFileName);
        //     }

        //     $renderer = new ImageRenderer(
        //             new RendererStyle(300,0),
        //             new SvgImageBackEnd()
        //         );

        //     $writer = new Writer($renderer);

        //     $fileName = Str::uuid()->toString().'.svg';
        //     Storage::disk('public')->put($fileName,$writer->writeString($catalog->signUpCode));
        //     $catalog->qrFileName = $fileName;
        // }
        // else {
        //     if ($catalog->qrFileName !== null) {
        //         Storage::disk('public')->delete($catalog->qrFileName);
        //         $catalog->qrFileName = null;
        //     }
        // }

        $catalog->save();

        return response()->json([...$catalog->toArray(),"qrURL" => $catalog->type == "qr" ? Storage::url($catalog->qrFileName) : null],201);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $event_id,string $catalog_id)
    {
        Validator::make(
            [
                "event_id" => $event_id,
                "catalog_id" => $catalog_id
            ],
            [
                "event_id" => "integer",
                "catalog_id"=>"integer"
            ]
        )->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $catalog = $event->catalogs->find($catalog_id);
        if (!$catalog) {
            return response()->json(["error" => "Catalog not found"],404);
        }

        if ($catalog->qrFileName !== null) {
            Storage::disk('public')->delete($catalog->qrFileName);
        }

        $catalog->delete();

        return response(status:200);
    }

    public function addMinutes(Request $request, $event_id, $catalog_id)
    {
        Validator::make(
            [
                "event_id" => $event_id,
                "catalog_id" => $catalog_id
            ],
            [
                "event_id" => "integer",
                "catalog_id" => "integer"
            ]
        )->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"], 404);
        }

        $catalog = $event->catalogs->find($catalog_id);
        if (!$catalog) {
            return response()->json(["error" => "Catalog not found"], 404);
        }

        if (!$catalog->isActive()) {
            return response()->json(["error" => "The catalog already finished"], 403);
        }

        $validated = $request->validate([
            "minutes" => "required|integer|min:1"
        ]);

        if ($catalog->lengthInMin + $validated["minutes"] > 180) {
            $catalog->lengthInMin = 180;
        } else {
            $catalog->lengthInMin = $catalog->lengthInMin + $validated["minutes"];
        }

        $catalog->save();

        return response()->json($catalog,200);
    }
    //helper functions
    public function tempUrl(Request $request, $event_id, $catalog_id){
        Validator::make(
            [
                "event_id" => $event_id,
                "catalog_id" => $catalog_id
            ],
            [
                "event_id" => "integer",
                "catalog_id"=>"integer"
            ]
        )->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $catalog = $event->catalogs->find($catalog_id);
        if (!$catalog) {
            return response()->json(["error" => "Catalog not found"],404);
        }

        return response()->json([
            "url" => Storage::temporaryUrl($catalog->qrFileName,now()->plus(minutes: 5))
        ],200);
    }
}
