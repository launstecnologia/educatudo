import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/educaclub_post.dart';
import 'educaclub_midia_cache.dart';

final educaClubRepositoryProvider = Provider(
  (ref) => EducaClubRepository(ref.read(dioProvider)),
);

final educaClubMidiaCacheProvider = Provider((ref) => EducaClubMidiaCache());

final educaClubMediaProvider = FutureProvider.autoDispose.family<Uint8List, int>((
  ref,
  id,
) async {
  final cache = ref.read(educaClubMidiaCacheProvider);
  return cache.obter(id, () => ref.read(educaClubRepositoryProvider).media(id));
});

class EducaClubRepository {
  const EducaClubRepository(this._dio);

  final Dio _dio;

  Future<EducaClubFeed> feed({int? alunoId, String? cursor}) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/educaclub/feed',
        queryParameters: {
          if (alunoId != null && alunoId > 0) 'aluno_id': alunoId,
          if (cursor != null && cursor.isNotEmpty) 'cursor': cursor,
        },
      );
      return EducaClubFeed.fromJson(response.data ?? const {});
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> reagir(int publicacaoId, String tipo) async {
    try {
      await _dio.post<void>('/educaclub/posts/$publicacaoId/reactions', data: {'tipo': tipo});
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> removerReacao(int publicacaoId) async {
    try {
      await _dio.delete<void>('/educaclub/posts/$publicacaoId/reactions');
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<List<String>> comentarios(int publicacaoId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>('/educaclub/posts/$publicacaoId/comments');
      final raw = response.data?['data'];
      if (raw is! List) return const [];
      return raw.whereType<Map>().map((item) {
        final nome = item['author_name']?.toString() ?? 'Responsável';
        final texto = item['text']?.toString() ?? '';
        return '$nome: $texto';
      }).toList();
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> comentar(int publicacaoId, String texto) async {
    try {
      await _dio.post<void>('/educaclub/posts/$publicacaoId/comments', data: {'text': texto});
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<List<EducaClubStory>> stories() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>('/educaclub/stories');
      final raw = response.data?['data'];
      if (raw is! List) return const [];
      return raw.whereType<Map>().map((item) {
        return EducaClubStory.fromJson(item.map((key, value) => MapEntry('$key', value)));
      }).toList();
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> verStory(int id) async {
    try {
      await _dio.post<void>('/educaclub/stories/$id/view');
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<List<EducaClubAlbum>> albums() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>('/educaclub/albums');
      final raw = response.data?['data'];
      if (raw is! List) return const [];
      return raw.whereType<Map>().map((item) {
        return EducaClubAlbum.fromJson(item.map((key, value) => MapEntry('$key', value)));
      }).toList();
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<Uint8List> media(int id) async {
    try {
      final response = await _dio.get<List<int>>(
        '/educaclub/media/$id',
        options: Options(
          responseType: ResponseType.bytes,
          receiveTimeout: const Duration(seconds: 45),
        ),
      );
      return Uint8List.fromList(response.data ?? const []);
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}
