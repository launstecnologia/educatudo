import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/school_communication.dart';

final schoolCommunicationRepositoryProvider = Provider(
  (ref) => SchoolCommunicationRepository(ref.read(dioProvider)),
);
final schoolCommunicationsProvider =
    FutureProvider.family<List<SchoolCommunication>, int>(
      (ref, studentId) =>
          ref.read(schoolCommunicationRepositoryProvider).list(studentId),
    );
final schoolMessagesProvider = FutureProvider.family<List<FamilyMessage>, int>(
  (ref, studentId) =>
      ref.read(schoolCommunicationRepositoryProvider).messages(studentId),
);
final schoolCommunicationProvider =
    FutureProvider.family<
      SchoolCommunication,
      ({int studentId, int communicationId})
    >(
      (ref, args) => ref
          .read(schoolCommunicationRepositoryProvider)
          .get(args.studentId, args.communicationId),
    );

class SchoolCommunicationRepository {
  const SchoolCommunicationRepository(this._dio);
  final Dio _dio;

  Future<List<SchoolCommunication>> list(int studentId) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/school-communications',
    );
    final raw = response.data is Map ? response.data['data'] : response.data;
    return raw is List
        ? raw.whereType<Map>().map((item) {
            return SchoolCommunication.fromJson(
              item.map((key, value) => MapEntry('$key', value)),
            );
          }).toList()
        : [];
  }

  Future<SchoolCommunication> get(int studentId, int id) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/school-communications/$id',
    );
    final raw = response.data is Map ? response.data['data'] : response.data;
    await _dio.post<dynamic>(
      '/students/$studentId/school-communications/$id/read',
    );
    return SchoolCommunication.fromJson(
      (raw as Map).map((key, value) => MapEntry('$key', value)),
    );
  }

  Future<void> reply(
    int studentId,
    int id,
    String message, {
    String? imagePath,
  }) async {
    if (!_hasContent(message, imagePath)) return;
    await _dio.post<dynamic>(
      '/students/$studentId/school-communications/$id/replies',
      data: _payload(message, imagePath),
    );
  }

  Future<List<FamilyMessage>> messages(int studentId) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/school-messages',
    );
    final raw = response.data is Map ? response.data['data'] : response.data;
    return raw is List
        ? raw
              .whereType<Map>()
              .map(
                (item) => FamilyMessage.fromJson(
                  item.map((key, value) => MapEntry('$key', value)),
                ),
              )
              .toList()
        : const [];
  }

  Future<void> sendMessage(
    int studentId,
    String message, {
    String? imagePath,
  }) async {
    if (!_hasContent(message, imagePath)) return;
    await _dio.post<dynamic>(
      '/students/$studentId/school-messages',
      data: _payload(message, imagePath),
    );
  }

  bool _hasContent(String message, String? imagePath) =>
      message.trim().isNotEmpty || (imagePath != null && imagePath.isNotEmpty);

  Object _payload(String message, String? imagePath) {
    if (imagePath == null || imagePath.isEmpty) {
      return {'message': message};
    }
    return FormData.fromMap({
      'message': message,
      'imagem': MultipartFile.fromFileSync(
        imagePath,
        filename: imagePath.split('/').last,
      ),
    });
  }
}
