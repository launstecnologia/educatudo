class EducaClubFeed {
  const EducaClubFeed({required this.posts, this.nextCursor});

  final List<EducaClubPost> posts;
  final String? nextCursor;

  factory EducaClubFeed.fromJson(Map<String, dynamic> json) {
    final raw = json['data'];
    final meta = json['meta'];
    final cursor = meta is Map ? meta['next_cursor']?.toString() : null;
    return EducaClubFeed(
      posts: raw is List
          ? raw.whereType<Map>().map((item) {
              return EducaClubPost.fromJson(
                item.map((key, value) => MapEntry('$key', value)),
              );
            }).toList()
          : const [],
      nextCursor: cursor == null || cursor.isEmpty ? null : cursor,
    );
  }
}

class EducaClubPost {
  const EducaClubPost({
    required this.id,
    required this.authorName,
    this.authorPhoto,
    required this.classes,
    this.studentClasses = const [],
    required this.text,
    required this.media,
    this.publishedAt,
    this.category,
    this.title,
    this.pinned = false,
    this.reactions = const {},
    this.myReaction,
    this.commentsCount = 0,
    this.commentsOpen = false,
    this.reactionsOpen = false,
  });

  final int id;
  final String authorName;
  final String? authorPhoto;
  final List<String> classes;
  final List<String> studentClasses;
  final String? publishedAt;
  final String? category;
  final String? title;
  final String text;
  final bool pinned;
  final List<EducaClubMedia> media;
  final Map<String, int> reactions;
  final String? myReaction;
  final int commentsCount;
  final bool commentsOpen;
  final bool reactionsOpen;

  factory EducaClubPost.fromJson(Map<String, dynamic> json) {
    final classes = json['classes'];
    final media = json['media'];
    final category = json['category'];
    return EducaClubPost(
      id: (json['id'] as num?)?.toInt() ?? 0,
      authorName: json['author_name']?.toString() ?? 'Escola',
      authorPhoto: _foto(json['author_photo']),
      classes: classes is List
          ? classes
              .whereType<Map>()
              .map((item) => item['name']?.toString() ?? '')
              .where((name) => name.isNotEmpty)
              .toList()
          : const [],
      studentClasses: _turmasFilho(json['student_classes']),
      publishedAt: json['published_at']?.toString(),
      category: category is Map ? category['name']?.toString() : null,
      title: json['title']?.toString(),
      text: json['text']?.toString() ?? '',
      pinned: json['pinned'] == true,
      media: media is List
          ? media.whereType<Map>().map((item) {
              final map = item.map((key, value) => MapEntry('$key', value));
              return EducaClubMedia(
                id: (map['id'] as num?)?.toInt() ?? 0,
                type: map['type']?.toString() ?? 'foto',
              );
            }).where((item) => item.id > 0).toList()
          : const [],
      reactions: _reacoes(json['reactions']),
      myReaction: json['my_reaction']?.toString(),
      commentsCount: (json['comments_count'] as num?)?.toInt() ?? 0,
      commentsOpen: json['comments_open'] == true || json['comments_open'] == 1,
      reactionsOpen: json['reactions_open'] == true || json['reactions_open'] == 1,
    );
  }

  EducaClubPost aplicarReacao(String tipo) {
    final mapa = Map<String, int>.from(reactions);
    final atual = (myReaction == null || myReaction!.isEmpty) ? null : myReaction;
    void baixar(String chave) {
      final total = (mapa[chave] ?? 0) - 1;
      if (total <= 0) {
        mapa.remove(chave);
      } else {
        mapa[chave] = total;
      }
    }

    if (atual == tipo) {
      baixar(tipo);
      return copyWith(reactions: mapa, myReaction: null);
    }
    if (atual != null) baixar(atual);
    mapa[tipo] = (mapa[tipo] ?? 0) + 1;
    return copyWith(reactions: mapa, myReaction: tipo);
  }

  EducaClubPost copyWith({
    Map<String, int>? reactions,
    Object? myReaction = _semMudanca,
    int? commentsCount,
  }) {
    return EducaClubPost(
      id: id,
      authorName: authorName,
      authorPhoto: authorPhoto,
      classes: classes,
      studentClasses: studentClasses,
      text: text,
      media: media,
      publishedAt: publishedAt,
      category: category,
      title: title,
      pinned: pinned,
      reactions: reactions ?? this.reactions,
      myReaction: identical(myReaction, _semMudanca) ? this.myReaction : myReaction as String?,
      commentsCount: commentsCount ?? this.commentsCount,
      commentsOpen: commentsOpen,
      reactionsOpen: reactionsOpen,
    );
  }
}

const _semMudanca = Object();

class EducaClubMedia {
  const EducaClubMedia({required this.id, this.type = 'foto'});

  final int id;
  final String type;
}

String? _foto(Object? raw) {
  final valor = raw?.toString().trim() ?? '';
  return valor.isEmpty ? null : valor;
}

List<String> _turmasFilho(Object? raw) {
  if (raw is! List) return const [];
  return raw.whereType<Map>().map((item) {
    final nome = item['name']?.toString() ?? '';
    final turma = item['class_name']?.toString() ?? '';
    if (turma.isEmpty) return nome;
    if (nome.isEmpty) return 'Turma $turma';
    return '$nome · turma $turma';
  }).where((linha) => linha.isNotEmpty).toList();
}

Map<String, int> _reacoes(Object? raw) {
  if (raw is! Map) return const {};
  return raw.map((key, value) => MapEntry('$key', (value as num?)?.toInt() ?? 0));
}

class EducaClubStory {
  const EducaClubStory({
    required this.id,
    required this.authorName,
    required this.mediaId,
    this.text = '',
    this.mediaType = 'foto',
  });

  final int id;
  final String authorName;
  final int mediaId;
  final String text;
  final String mediaType;

  factory EducaClubStory.fromJson(Map<String, dynamic> json) {
    return EducaClubStory(
      id: (json['id'] as num?)?.toInt() ?? 0,
      authorName: json['author_name']?.toString() ?? '',
      mediaId: (json['media_id'] as num?)?.toInt() ?? 0,
      text: json['text']?.toString() ?? '',
      mediaType: json['media_type']?.toString() ?? 'foto',
    );
  }
}

class EducaClubAlbum {
  const EducaClubAlbum({
    required this.id,
    required this.title,
    required this.media,
    this.description = '',
  });

  final int id;
  final String title;
  final String description;
  final List<EducaClubMedia> media;

  factory EducaClubAlbum.fromJson(Map<String, dynamic> json) {
    final media = json['media'];
    return EducaClubAlbum(
      id: (json['id'] as num?)?.toInt() ?? 0,
      title: json['title']?.toString() ?? '',
      description: json['description']?.toString() ?? '',
      media: media is List
          ? media.whereType<Map>().map((item) {
              final map = item.map((key, value) => MapEntry('$key', value));
              return EducaClubMedia(
                id: (map['id'] as num?)?.toInt() ?? 0,
                type: map['type']?.toString() ?? 'foto',
              );
            }).where((item) => item.id > 0).toList()
          : const [],
    );
  }
}
