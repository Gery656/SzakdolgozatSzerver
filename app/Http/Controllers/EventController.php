<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class EventController extends Controller
{
    /**
     * List of users events
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request){
        return response()->json($request->user()->events,200);
    }

    /**
     * Store a newly created event in storage.
     */
    public function store(Request $request)
    {
        // $validated = $request->validate([
        //     'name' => "required|string",
        //     'description' => "required|string|max:200",
        // ]);

        $validator = Validator::make($request->all(),[
            'name' => "required|string",
            'description' => "required|string|max:200",
        ],[
            "required" => ":attribute mező kitöltése kötelező!",
            "string" => ":attribute mezőnek szövegnek kell lennie!",
            "max" => ":attribute mező maximum :max karakterből állhat!"
        ],[
            'name' => "Név",
            'description' => "Leírás",
        ]);

        $validated = $validator->validated();

        $newEvent = $request->user()->events()->create($validated);
        return response()->json($newEvent,201);
    }

    /**
     * Display the specified event.
     */
    public function show(Request $request, string $id)
    {
        Validator::make(["id"=>$id],["id"=>"integer"])->validate();
        $event = $request->user()->events()->find($id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }


        return response()->json($event,200);
    }

    /**
     * Update the specified event in storage.
     */
    public function update(Request $request, string $id)
    {
        Validator::make(["id"=>$id],["id"=>"integer"])->validate();

        $event = $request->user()->events()->find($id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $validator = Validator::make($request->all(),[
            'name' => "string|required_without:description",
            'description' => "string|max:200|required_without:name",
        ],[
            "required_without" => "Legalább az egyik mező módosítása kötelező!",
            "string" => ":attribute mezőnek szövegnek kell lennie!",
            "max" => ":attribute mező maximum :max karakterből állhat!"
        ],[
            'name' => "Név",
            'description' => "Leírás",
        ]);

        $validated = $validator->validated();

        $event->name = $validated["name"] ?? $event->name;
        $event->description = $validated["description"] ?? $event->description;
        $event->save();


        return response()->json($event,201);
    }

    /**
     * Remove the specified event from storage.
     */
    public function destroy(Request $request,string $id)
    {
        Validator::make(["id"=>$id],["id"=>"integer"])->validate();

        $event = $request->user()->events()->find($id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $event->delete();
        return response(status:200);
    }
}
