import 'package:flutter/material.dart';

import '../../../core/config/app_config.dart';
import '../domain/student.dart';

class StudentAvatar extends StatelessWidget {
  const StudentAvatar({required this.student, this.radius = 20, super.key});

  final Student student;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final url = _absolute(student.photoUrl);
    final letter = student.name.trim().isEmpty
        ? '?'
        : student.name.characters.first;
    final fallback = CircleAvatar(
      radius: radius,
      backgroundColor: const Color(0xFFDCE9FF),
      child: Text(
        letter,
        style: TextStyle(
          fontSize: radius * .9,
          fontWeight: FontWeight.bold,
          color: const Color(0xFF1D4ED8),
        ),
      ),
    );
    if (url == null) return fallback;
    return ClipOval(
      child: Image.network(
        url,
        width: radius * 2,
        height: radius * 2,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => fallback,
        loadingBuilder: (context, child, progress) =>
            progress == null ? child : fallback,
      ),
    );
  }

  String? _absolute(String? raw) {
    final value = raw?.trim() ?? '';
    if (value.isEmpty) return null;
    if (value.startsWith('http://') || value.startsWith('https://')) {
      return value;
    }
    final origin = AppConfig.apiOrigin.endsWith('/')
        ? AppConfig.apiOrigin.substring(0, AppConfig.apiOrigin.length - 1)
        : AppConfig.apiOrigin;
    if (value.startsWith('/')) return '$origin$value';
    return '$origin/$value';
  }
}
