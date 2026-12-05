import 'package:flutter/material.dart';

import '../../../school_discovery/domain/school_brand.dart';

/// Logo da escola em quadrado arredondado; sem logo, inicial da escola.
class SchoolLogoAvatar extends StatelessWidget {
  const SchoolLogoAvatar({required this.school, this.size = 44, super.key});

  final SchoolBrand school;
  final double size;

  @override
  Widget build(BuildContext context) {
    final color =
        school.palette?.primary ?? Theme.of(context).colorScheme.primary;
    final fallback = Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(size * 0.28),
      ),
      child: Text(
        school.name.trim().isEmpty ? '?' : school.name.trim()[0].toUpperCase(),
        style: TextStyle(
          color: color,
          fontSize: size * 0.45,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
    final logo = school.logoUrl;
    if (logo == null) return fallback;
    return ClipRRect(
      borderRadius: BorderRadius.circular(size * 0.28),
      child: Image.network(
        logo,
        width: size,
        height: size,
        fit: BoxFit.contain,
        errorBuilder: (_, _, _) => fallback,
        loadingBuilder: (_, child, progress) =>
            progress == null ? child : fallback,
      ),
    );
  }
}
