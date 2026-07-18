<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class DocumentController extends Controller
{
    public function index()
    {
        return response()->json(
            Document::with([
                'booking.resident',
                'booking.room.dorm',
            ])->get()
        );
    }

    public function show($id)
    {
        $document = Document::with([
            'booking.resident',
            'booking.room.dorm',
        ])->find($id);

        if (!$document) {
            return response()->json([
                'message' => 'Document not found',
            ], 404);
        }

        return response()->json($document);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'booking_id' => 'required|integer|exists:booking,booking_id',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
            'file_path' => 'nullable|string',
            'document_type' => 'nullable|string|max:100',
            'document_status' => 'nullable|string|in:pending,approved,rejected',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Document validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $filePath = null;

        if ($request->hasFile('document_file')) {
            $filePath = $this->saveUploadedDocumentFile($request);
        } else {
            $filePath = $this->saveDocumentFile($request->file_path);
        }

        $document = Document::create([
            'booking_id' => $request->booking_id,
            'file_path' => $filePath,
            'document_type' => $request->document_type ?? 'Document',
            'document_status' => $request->document_status ?? 'pending',
            'uploaded_at' => now(),
        ]);

        return response()->json([
            'message' => 'Document added successfully',
            'data' => $document->load([
                'booking.resident',
                'booking.room.dorm',
            ]),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $document = Document::find($id);

        if (!$document) {
            return response()->json([
                'message' => 'Document not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'booking_id' => 'sometimes|required|integer|exists:booking,booking_id',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
            'file_path' => 'nullable|string',
            'document_type' => 'nullable|string|max:100',
            'document_status' => 'nullable|string|in:pending,approved,rejected',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Document update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('booking_id')) {
            $document->booking_id = $request->booking_id;
        }

        if ($request->hasFile('document_file')) {
            $this->deleteOldDocumentFile($document->file_path);
            $document->file_path = $this->saveUploadedDocumentFile($request);
        } elseif ($request->has('file_path')) {
            $document->file_path = $this->saveDocumentFile($request->file_path);
        }

        if ($request->has('document_type')) {
            $document->document_type = $request->document_type;
        }

        if ($request->has('document_status')) {
            $document->document_status = $request->document_status;
        }

        $document->save();

        return response()->json([
            'message' => 'Document updated successfully',
            'data' => $document->load([
                'booking.resident',
                'booking.room.dorm',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $document = Document::find($id);

        if (!$document) {
            return response()->json([
                'message' => 'Document not found',
            ], 404);
        }

        $this->deleteOldDocumentFile($document->file_path);

        $document->delete();

        return response()->json([
            'message' => 'Document deleted successfully',
        ]);
    }

    private function saveUploadedDocumentFile(Request $request)
    {
        $file = $request->file('document_file');

        if (!$file) {
            return null;
        }

        $path = $file->store('documents', 'public');

        return '/storage/' . $path;
    }

    private function deleteOldDocumentFile($filePath)
    {
        if (!$filePath) {
            return;
        }

        if (!str_starts_with($filePath, '/storage/')) {
            return;
        }

        $storagePath = str_replace('/storage/', '', $filePath);

        if (Storage::disk('public')->exists($storagePath)) {
            Storage::disk('public')->delete($storagePath);
        }
    }

    private function saveDocumentFile($filePath)
    {
        if (!$filePath) {
            return null;
        }

        if (!str_starts_with($filePath, 'data:')) {
            return $filePath;
        }

        $matches = [];

        if (!preg_match('/^data:(.*?);base64,(.*)$/', $filePath, $matches)) {
            return $filePath;
        }

        $mimeType = $matches[1];
        $base64Data = $matches[2];

        $extension = $this->getExtensionFromMimeType($mimeType);

        $folderPath = public_path('uploads/documents');

        if (!File::exists($folderPath)) {
            File::makeDirectory($folderPath, 0755, true);
        }

        $fileName = 'document_' . time() . '_' . uniqid() . '.' . $extension;

        $fullPath = $folderPath . DIRECTORY_SEPARATOR . $fileName;

        File::put($fullPath, base64_decode($base64Data));

        return '/uploads/documents/' . $fileName;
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

        if ($mimeType === 'application/pdf') {
            return 'pdf';
        }

        if ($mimeType === 'application/msword') {
            return 'doc';
        }

        if ($mimeType === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return 'docx';
        }

        return 'txt';
    }
}