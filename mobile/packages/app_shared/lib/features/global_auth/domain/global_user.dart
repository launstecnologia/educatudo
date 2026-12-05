import '../../auth/domain/parent.dart';

/// Conta global do App Educa (e-mail + senha). Não é o responsável de uma
/// escola: o vínculo com cada escola é uma camada separada.
class GlobalUser {
  const GlobalUser({
    required this.id,
    required this.name,
    this.email,
    this.photoUrl,
  });

  final String id;
  final String name;
  final String? email;
  final String? photoUrl;

  factory GlobalUser.fromJson(Map<String, dynamic> json) {
    final photo = json['photo_url'] ?? json['foto_url'];
    return GlobalUser(
      id: '${json['id'] ?? ''}',
      name: (json['name'] ?? json['nome'] ?? '') as String,
      email: json['email'] as String?,
      photoUrl: photo is String && photo.trim().isNotEmpty
          ? photo.trim()
          : null,
    );
  }

  /// Telas compartilhadas (home, perfil) ainda leem [Parent].
  Parent toParent() => Parent(
    id: int.tryParse(id) ?? 0,
    name: name,
    email: email,
    photoUrl: photoUrl,
  );
}

class GlobalAuthResult {
  const GlobalAuthResult({this.accessToken, this.refreshToken, this.user});

  final String? accessToken;
  final String? refreshToken;
  final GlobalUser? user;

  bool get hasSession => accessToken != null && accessToken!.isNotEmpty;
}
