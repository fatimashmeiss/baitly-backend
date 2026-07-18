<?php

namespace App\Http\Controllers;

use App\Models\Image;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ImageController extends Controller
{
    public function index()
    {
        return response()->json(
            Image::with([
                'dorm',
                'room',
                'maintenanceRequest',
            ])->get()
        );
    }

    public function show($id)
    {
        $image = Image::with([
            'dorm',
            'room',
            'maintenanceRequest',
        ])->find($id);

        if (!$image) {
            return response()->json([
                'message' => 'Image not found',
            ], 404);
        }

        return response()->json($image);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'dorm_id' => 'nullable|integer|exists:dorm,dorm_id',
            'room_id' => 'nullable|integer|exists:room,room_id',
            'maintenance_request_id' => 'nullable|integer|exists:maintenancerequest,maintenance_request_id',
            'image_file' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'image_url' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Image validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (!$request->hasFile('image_file') && !$request->filled('image_url')) {
            return response()->json([
                'message' => 'Please upload an image file.',
            ], 422);
        }

        $imageUrl = null;

        if ($request->hasFile('image_file')) {
            $imageUrl = $this->saveUploadedImageFile($request);
        } else {
            $imageUrl = $this->saveImageFile($request->image_url);
        }

        $data = [
            'dorm_id' => $request->dorm_id,
            'room_id' => $request->room_id,
            'maintenance_request_id' => $request->maintenance_request_id,
            'image_url' => $imageUrl,
        ];

        if (Schema::hasColumn('image', 'uploaded_at')) {
            $data['uploaded_at'] = now();
        }

        $image = Image::create($data);

        return response()->json([
            'message' => 'Image added successfully',
            'data' => $image->load([
                'dorm',
                'room',
                'maintenanceRequest',
            ]),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $image = Image::find($id);

        if (!$image) {
            return response()->json([
                'message' => 'Image not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'dorm_id' => 'nullable|integer|exists:dorm,dorm_id',
            'room_id' => 'nullable|integer|exists:room,room_id',
            'maintenance_request_id' => 'nullable|integer|exists:maintenancerequest,maintenance_request_id',
            'image_file' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'image_url' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Image update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('dorm_id')) {
            $image->dorm_id = $request->dorm_id;
        }

        if ($request->has('room_id')) {
            $image->room_id = $request->room_id;
        }

        if ($request->has('maintenance_request_id')) {
            $image->maintenance_request_id = $request->maintenance_request_id;
        }

        if ($request->hasFile('image_file')) {
            $this->deleteOldImageFile($image->image_url);
            $image->image_url = $this->saveUploadedImageFile($request);
        } elseif ($request->has('image_url')) {
            $image->image_url = $this->saveImageFile($request->image_url);
        }

        $image->save();

        return response()->json([
            'message' => 'Image updated successfully',
            'data' => $image->load([
                'dorm',
                'room',
                'maintenanceRequest',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $image = Image::find($id);

        if (!$image) {
            return response()->json([
                'message' => 'Image not found',
            ], 404);
        }

        $this->deleteOldImageFile($image->image_url);

        $image->delete();

        return response()->json([
            'message' => 'Image deleted successfully',
        ]);
    }

    private function saveUploadedImageFile(Request $request)
    {
        $file = $request->file('image_file');

        if (!$file) {
            return null;
        }

        $path = $file->store('images', 'public');

        return '/storage/' . $path;
    }

    private function deleteOldImageFile($imageUrl)
    {
        if (!$imageUrl) {
            return;
        }

        if (!str_starts_with($imageUrl, '/storage/')) {
            return;
        }

        $storagePath = str_replace('/storage/', '', $imageUrl);

        if (Storage::disk('public')->exists($storagePath)) {
            Storage::disk('public')->delete($storagePath);
        }
    }

    private function saveImageFile($imageUrl)
    {
        if (!$imageUrl) {
            return null;
        }

        if (!str_starts_with($imageUrl, 'data:')) {
            return $imageUrl;
        }

        $matches = [];

        if (!preg_match('/^data:(.*?);base64,(.*)$/', $imageUrl, $matches)) {
            return $imageUrl;
        }

        $mimeType = $matches[1];
        $base64Data = $matches[2];

        $extension = $this->getExtensionFromMimeType($mimeType);

        $folderPath = public_path('uploads/images');

        if (!File::exists($folderPath)) {
            File::makeDirectory($folderPath, 0755, true);
        }

        $fileName = 'image_' . time() . '_' . uniqid() . '.' . $extension;

        $fullPath = $folderPath . DIRECTORY_SEPARATOR . $fileName;

        File::put($fullPath, base64_decode($base64Data));

        return '/uploads/images/' . $fileName;
    }

    private function getExtensionFromMimeType($mimeType)
    {
        if ($mimeType === 'image/jpeg') {
            return 'jpg';
        }

        if ($mimeType === 'image/png') {
            return 'png';
        }

        if ($mimeType === 'image/webp') {
            return 'webp';
        }

        if ($mimeType === 'image/gif') {
            return 'gif';
        }

        return 'png';
    }
}