<?php

namespace App\Http\Controllers;

use App\Models\BluetoothDevice;
use App\Models\Catalog;
use App\Models\Event;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ApiController extends Controller
{
    public function getUserResources(Request $request){

        $request->user()->bluetoothDevices;
        $responseData = ["user"=>$request->user()->makeHidden(["events"])];
        $responseData = [...$responseData, "events" => []];
        foreach ($request->user()->events as $event) {

            $eventData = [
                ...$event->toArray(),
                "mandatoryTo" => $event->mandatoryToUsers()->select("name","email","identifier")->get(),
                "catalogs" => []
                ];

            foreach ($event->catalogs as $catalog) {
                $catalogData=[
                    ...$catalog->toArray(),
                    "signedUp"=>[]
                ];

                foreach ($catalog->users as $user) {
                    $catalogData['signedUp'][] = [
                        "name" => $user->name,
                        "email" => $user->email,
                        "identifier" => $user->identifier,
                        "time" => $user->pivot->created_at->format("Y-m-d H:i:s"),
                    ];
                }

                $eventData["catalogs"][]=$catalogData;
            }

            $responseData["events"][] = $eventData;
        }

        return response()->json($responseData,200);
    }

    public function getMandatoryEvents(Request $request){
        return response()->json($request->user()->mandatoryEvents,200);
    }

    public function getActiveMandatoryCatalogs(Request $request)
    {
        $activeCatalogs = [];
        foreach ($request->user()->mandatoryEvents as $event) {
            foreach ($event->catalogs as $catalog) {

                $alreadySignedUp = $catalog->users()->find($request->user()->id) !== null;

                if ($catalog->isActive() && !$alreadySignedUp) {
                    $activeCatalogs[] = [...$catalog->makeHidden(["event_id","signUpCode","latitude","longitude","qrFileName","bluetooth_device_id","updated_at"])->toArray(),"BLEIdentifier" => $catalog->bluetoothDevice->code ?? null];
                }
            }
        }

        return response()->json($activeCatalogs,200);
    }

    public function getMandatory(Request $request){
        $catalogsByEvent = [];
        foreach ($request->user()->mandatoryEvents as $event) {
            $activeCatalogs = [];
            foreach ($event->catalogs as $catalog) {
                if (now() <= Carbon::parse($catalog->created_at)->addMinutes($catalog->lengthInMin)) {
                    $activeCatalogs[] = $catalog->makeHidden(["event_id"]);
                }
            }

            if ($activeCatalogs) {
                $catalogsByEvent = [
                    ...$catalogsByEvent,
                    [
                    ...$event->toArray(),
                    "catalogs" => $activeCatalogs
                    ]
                ];
            }
        }

        return response()->json($catalogsByEvent,200);
    }

    public function signUp(Request $request)
    {

        //validation

        $validator = Validator::make($request->all(),[
            "code" => "required|string",
            "latitude" => "numeric|between:-90,90",
            "longitude" => "numeric|between:-180,180"
        ], [
            'required' => ":attribute mező kitöltése kötelező!",
            'string' => ":attribute mezőnek szövegnek kell lennie!",
            'numeric' => ":attribute mezőnek számnak kell lennie!",
            'between' => ":attribute mezőnek :min és :max között kell lennie!",
        ],[
            "code" => "Kód",
            "latitude" => "Magasság",
            "longitude" => "Hosszúság"
        ]);

        $validated = $validator->validated();

        //check if a catalog exists and active by that code
        $codeData = Catalog::isCodeAvailable($validated["code"]);
        if ($codeData["isAvailable"]) {
            return response()->json(["errors" =>["code" => ["Sikertelen jelentkezés!"]]], 422);
        }

        //get the catalog if so
        $catalog = $codeData["activeCatalog"];

        //check if its supposed to be a bluetooth catalog
        if ($catalog?->type === "bluetooth") {
            return response()->json(["error" => "For bluetooth catalogs use the /signup/bluetooth route."], 404);
        }

        //check if the user is already signed up on this catalog
        $isSignedUp = $catalog?->users->contains($request->user()->id);
        if ($isSignedUp) {
            return response()->json(["errors" =>  ["code" => ["Már jelentkezett!"]]], 422);
        }

        //check if gps location has to be checked
        if ($catalog?->isGPSNeeded) {
            //if so, check if the neccessary fields are provided
            if (!isset($validated["latitude"]) || !isset($validated["longitude"])) {
                return response()->json(["errors" => ["code" =>["Sikertelen jelentkezés!"]]], 422);
            }

            //check if provided coordinates are nearby
            $dist = Catalog::haversineGreatCircleDistance(
                $catalog->latitude,
                $catalog->longitude,
                $validated["latitude"],
                $validated["longitude"]
            );

            if ($dist > env("MAX_ACCEPTED_DISTANCE_IN_METERS")) {
                return response()->json(["errors" => ["location" => ["Kerülj közelebb az ellenőrzés helyéhez!"]]], 422);
            }
        }

        //assign the user to this catalog
        $catalog?->users()?->attach($request->user());
        return response()->json(["eventName" => $catalog?->event->name, "catalogName" => $catalog?->name], 200);

    }

    public function signUpWithBluetooth(Request $request){
        //validation
        // $validated = $request->validate([
        //     "bluetoothDeviceIdentifier" => "required|string|max:20",
        //     "latitude" => "numeric|between:-90,90",
        //     "longitude" => "numeric|between:-180,180",
        //     "uuids" => "required|array",
        //     "uuids.*" => "required|uuid"
        // ]);

        $validator = Validator::make($request->all(),[
            "bluetoothDeviceIdentifier" => "required|string|max:20",
            "latitude" => "numeric|between:-90,90",
            "longitude" => "numeric|between:-180,180",
            "uuids" => "required|array",
            "uuids.*" => "required|uuid"
        ],[
            'bluetoothDeviceIdentifier.required' => "Érvényes jelige szükséges!",
            'required' => ":attribute mező kitöltése kötelező!",
            'uuids.required' => "Nem sikerült érzékelni a jelet!",
            'string' => ":attribute mezőnek szövegnek kell lennie!",
            'bluetoothDeviceIdentifier.max' => "Érvényes jelige szükséges!",
            'max' => ":attribute mező maximum :max hosszú lehet!",
            'numeric' => ":attribute mezőnek számnak kell lennie!",
            'between' => ":attribute mező értékének :min és :max között kell lennie!",
            'bluetoothDeviceIdentifier.array' => "Nem sikerült érzékelni a jelet!",
            'uuid' => ":attribute mező értékének érvényes uuid formátuma kell hogy legyen!",
        ],[
            "bluetoothDeviceIdentifier" => "Jelige",
            "latitude" => "Magassági érték",
            "longitude" => "Hosszúségi érték",
            "uuids" => "UUID-k",
            "uuids.*" => ":position. UUID"
        ]);
        $validated = $validator->validated();

        //find the referred bluetooth device and check if it exists
        $device = BluetoothDevice::where('code',$validated["bluetoothDeviceIdentifier"])->first();
        if (!$device) {
            return response()->json(["errors" => ["bluetoothDeviceIdentifier" => ["Nem sikerült érzékelni a jelet!" ]]], 422);
        }

        //check if the device's uuid appears in the provided list
        if (!in_array($device->uuid,$validated["uuids"])) {
            return response()->json(["errors" => ["bluetoothDeviceIdentifier" => ["Nem sikerült érzékelni a jelet!"]]], 422);
        }

        //get all catalogs that uses this device
        $possibleCatalogs = Catalog::where('bluetooth_device_id',$device->id)->get();
        //find the active catalog
        $catalog = $possibleCatalogs->first(function ($catalog){return $catalog->isActive();});
        if (!$catalog) {
            return response()->json(["errors" => ["bluetoothDeviceIdentifier" => ["Nem sikerült érzékelni a jelet!"]]], 422);
        }

        //check if the user is already signed up on this catalog
        $isSignedUp = $catalog?->users->contains($request->user()->id);
        if ($isSignedUp) {
            return response()->json(["errors" => ["bluetoothDeviceIdentifier" => ["Már jelentkezett!"]]], 422);
        }

        //check if gps location has to be checked
        if ($catalog->isGPSNeeded) {
            //if so, check if the neccessary fields are provided
            if (!isset($validated["latitude"]) || !isset($validated["longitude"])) {
                return response()->json(["errors" =>  ["location"=> ["Magassági és hosszúsági értékek megadása kötelező!"]]], 422);
            }

            //check if provided coordinates are nearby
            $dist = Catalog::haversineGreatCircleDistance(
                $catalog->latitude,
                $catalog->longitude,
                $validated["latitude"],
                $validated["longitude"]
            );

            if ($dist > env("MAX_ACCEPTED_DISTANCE_IN_METERS")) {
                return response()->json(["errors" => ["location" => ["Kerülj közelebb az ellenőrzés helyéhez!"]]], 422);
            }
        }

        //assign the user to this catalog
        $catalog->users()->attach($request->user());
        return response()->json(["eventName" => $catalog?->event->name, "catalogName" => $catalog?->name], 200);
    }

    //test routes
    public function allActive($code){
        $catalogs = Catalog::where('signUpCode',$code)->get();

        $isAvailable = true;
        $activeCatalog = null;

        if ($catalogs) {
            foreach ($catalogs as $catalog) {
                if ($catalog->isActive()) {
                    $isAvailable = false;
                    $activeCatalog = $catalog;
                    break;
                }
            }
        }

        return response()->json(["available"=>$isAvailable, "catalog" => $activeCatalog],200);
    }

    public function distance(Request $request){
        $validated = $request->validate([
            "fromLat" => "required|numeric|between:-90,90",
            "fromLon" => "required|numeric|between:-180,180",
            "toLat" => "required|numeric|between:-90,90",
            "toLon" => "required|numeric|between:-180,180"

        ]);

        $dist = Catalog::haversineGreatCircleDistance($validated["fromLat"],$validated["fromLon"],$validated["toLat"],$validated["toLon"]);

        return response()->json([
            "distanceInMeters" => $dist,
            "acceptedUnder" => env("MAX_ACCEPTED_DISTANCE_IN_METERS"),
            "accepted" => $dist <= env("MAX_ACCEPTED_DISTANCE_IN_METERS")
            ],200);
    }

    public function isDeviceUsedRN($device_id){
        $device = BluetoothDevice::find($device_id);

        return response()->json([
            "catalogs" => $device->catalogs,
            "canBeUsed" => $device->canBeUsed()
        ],200);
    }

    public function catalogsDeviceInfo($catalog_id){
        $catalog = Catalog::find($catalog_id);

        return response()->json([
            ...$catalog->toArray(),
            "device" => $catalog->bluetoothDevice
        ],200);
    }
}
