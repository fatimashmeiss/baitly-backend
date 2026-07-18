<?php

namespace App\Http\Controllers;

use App\Models\Dorm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class DormController extends Controller
{
    public function index()
    {
        $dorms = Dorm::with($this->dormRelations())
            ->orderByDesc('dorm_id')
            ->get()
            ->map(function ($dorm) {
                return $this->attachPrimaryImage($dorm);
            })
            ->values();

        return response()->json($dorms);
    }

    public function show($id)
    {
        $dorm = Dorm::with($this->dormRelations())->find($id);

        if (!$dorm) {
            return response()->json([
                'message' => 'Dorm not found',
            ], 404);
        }

        return response()->json($this->attachPrimaryImage($dorm));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'dorm_name' => 'required|string|max:100',
            'city' => 'nullable|string|max:100',
            'area' => 'nullable|string|max:100',
            'street' => 'nullable|string|max:100',
            'building_number' => 'nullable|string|max:50',
            'gps_location' => 'nullable|string|max:255',
            'dorm_description' => 'nullable|string',
            'eligibility_requirements' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:100',
            'contact_phone' => 'nullable|string|max:20',
            'rating' => 'nullable|numeric|min:0|max:5',
            'admin_id' => 'nullable|integer|exists:admin,admin_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Dorm validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = [
            'dorm_name' => $request->dorm_name,
            'city' => $request->city,
            'area' => $request->area,
            'street' => $request->street,
            'building_number' => $request->building_number,
            'gps_location' => $request->gps_location,
            'dorm_description' => $request->dorm_description,
            'eligibility_requirements' => $request->eligibility_requirements,
            'contact_email' => $request->contact_email,
            'contact_phone' => $request->contact_phone,
            'rating' => $request->rating ?? 0,
            'admin_id' => $request->admin_id,
        ];

        if (Schema::hasColumn('dorm', 'created_at')) {
            $data['created_at'] = now();
        }

        $dorm = Dorm::create($data);
        $dorm->load($this->dormRelations());

        return response()->json([
            'message' => 'Dorm added successfully',
            'data' => $this->attachPrimaryImage($dorm),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $dorm = Dorm::find($id);

        if (!$dorm) {
            return response()->json([
                'message' => 'Dorm not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'dorm_name' => 'sometimes|required|string|max:100',
            'city' => 'nullable|string|max:100',
            'area' => 'nullable|string|max:100',
            'street' => 'nullable|string|max:100',
            'building_number' => 'nullable|string|max:50',
            'gps_location' => 'nullable|string|max:255',
            'dorm_description' => 'nullable|string',
            'eligibility_requirements' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:100',
            'contact_phone' => 'nullable|string|max:20',
            'rating' => 'nullable|numeric|min:0|max:5',
            'admin_id' => 'nullable|integer|exists:admin,admin_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Dorm update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $allowedFields = [
            'dorm_name',
            'city',
            'area',
            'street',
            'building_number',
            'gps_location',
            'dorm_description',
            'eligibility_requirements',
            'contact_email',
            'contact_phone',
            'rating',
            'admin_id',
        ];

        foreach ($allowedFields as $field) {
            if ($request->has($field)) {
                $dorm->$field = $request->$field;
            }
        }

        $dorm->save();
        $dorm->load($this->dormRelations());

        return response()->json([
            'message' => 'Dorm updated successfully',
            'data' => $this->attachPrimaryImage($dorm),
        ]);
    }

    public function destroy($id)
    {
        $dorm = Dorm::find($id);

        if (!$dorm) {
            return response()->json([
                'message' => 'Dorm not found',
            ], 404);
        }

        $dorm->delete();

        return response()->json([
            'message' => 'Dorm deleted successfully',
        ]);
    }

    private function dormRelations()
    {
        return [
            'admin',
            'rooms',
            'reviews',
            'images' => function ($query) {
                $query->orderBy('image_id');
            },
        ];
    }

    private function attachPrimaryImage(Dorm $dorm)
    {
        $firstImage = $dorm->images->first();

        $dorm->setAttribute(
            'primary_image_url',
            $firstImage ? $firstImage->image_url : null
        );

        return $dorm;
    }
}
