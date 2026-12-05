class Parent {
  const Parent({
    required this.id,
    required this.name,
    this.email,
    this.photoUrl,
    this.mustChangePassword = false,
  });

  final int id;
  final String name;
  final String? email;
  final String? photoUrl;
  final bool mustChangePassword;

  Parent copyWith({
    int? id,
    String? name,
    String? email,
    String? photoUrl,
    bool? mustChangePassword,
  }) {
    return Parent(
      id: id ?? this.id,
      name: name ?? this.name,
      email: email ?? this.email,
      photoUrl: photoUrl ?? this.photoUrl,
      mustChangePassword: mustChangePassword ?? this.mustChangePassword,
    );
  }

  factory Parent.fromJson(Map<String, dynamic> json) {
    final photo = json['photo_url'] ?? json['foto_url'];
    return Parent(
      id: (json['id'] as num).toInt(),
      name: json['name'] as String? ?? json['nome'] as String? ?? '',
      email: json['email'] as String?,
      photoUrl: photo is String && photo.trim().isNotEmpty ? photo.trim() : null,
      mustChangePassword: json['must_change_password'] as bool? ?? false,
    );
  }
}
