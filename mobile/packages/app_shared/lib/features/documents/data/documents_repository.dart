import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/family_documents.dart';

final documentsRepositoryProvider = Provider(
  (ref) => DocumentsRepository(ref.read(dioProvider)),
);

final documentsProvider = FutureProvider.family<FamilyDocuments, int>(
  (ref, studentId) => ref.read(documentsRepositoryProvider).load(studentId),
);

class DocumentsRepository {
  const DocumentsRepository(this._dio);

  final Dio _dio;

  Future<FamilyDocuments> load(int studentId) async {
    try {
      final response = await _dio.get<dynamic>('/students/$studentId/documents');
      final body = response.data is Map ? response.data as Map : const {};
      final raw = body['data'] is Map ? body['data'] as Map : const {};
      final meta = body['meta'] is Map ? body['meta'] as Map : const {};
      return FamilyDocuments.fromJson(
        _map(raw),
        available: meta['available'] != false,
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> upload(int studentId, String type, String path) async {
    try {
      await _dio.post<dynamic>(
        '/students/$studentId/documents',
        data: FormData.fromMap({
          'tipo': type,
          'arquivo': MultipartFile.fromFileSync(path, filename: path.split('/').last),
        }),
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> saveHealth(int studentId, HealthRecord record) async {
    try {
      await _dio.post<dynamic>(
        '/students/$studentId/documents/health',
        data: record.toJson(),
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<List<int>> fileBytes(int studentId, int fileId) async {
    try {
      final response = await _dio.get<List<int>>(
        '/students/$studentId/documents/$fileId/file',
        options: Options(responseType: ResponseType.bytes),
      );
      return response.data ?? const [];
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> accept(int studentId, int declarationId) async {
    try {
      await _dio.post<dynamic>(
        '/students/$studentId/documents/declarations/$declarationId/accept',
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}

Map<String, dynamic> _map(Map raw) =>
    raw.map((key, value) => MapEntry('$key', value));
