import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/class_file.dart';

final classFilesRepositoryProvider = Provider(
  (ref) => ClassFilesRepository(ref.read(dioProvider)),
);

final classFilesProvider =
    FutureProvider.family<List<ClassFileSummary>, int>(
      (ref, studentId) =>
          ref.read(classFilesRepositoryProvider).list(studentId),
    );

final classFileDetailProvider =
    FutureProvider.family<ClassFileDetail, ({int studentId, int fileId})>(
      (ref, args) => ref
          .read(classFilesRepositoryProvider)
          .detail(args.studentId, args.fileId),
    );

class ClassFilesRepository {
  const ClassFilesRepository(this._dio);

  final Dio _dio;

  Future<List<ClassFileSummary>> list(int studentId) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/class-files',
    );
    final raw = response.data is Map ? response.data['data'] : response.data;
    if (raw is! List) return const [];
    return raw
        .whereType<Map>()
        .map(
          (item) => ClassFileSummary.fromJson(
            item.map((key, value) => MapEntry('$key', value)),
          ),
        )
        .toList();
  }

  Future<ClassFileDetail> detail(int studentId, int fileId) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/class-files/$fileId',
    );
    final raw = response.data is Map ? response.data['data'] : response.data;
    if (raw is! Map) {
      throw DioException(
        requestOptions: response.requestOptions,
        message: 'Arquivo não encontrado.',
      );
    }
    return ClassFileDetail.fromJson(
      raw.map((key, value) => MapEntry('$key', value)),
    );
  }

  Future<List<int>> attachmentBytes(int studentId, int attachmentId) async {
    final response = await _dio.get<List<int>>(
      '/students/$studentId/class-files/attachments/$attachmentId',
      options: Options(responseType: ResponseType.bytes),
    );
    return response.data ?? const [];
  }
}
