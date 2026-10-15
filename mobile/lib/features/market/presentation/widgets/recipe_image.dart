import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

class RecipeImage extends StatelessWidget {
  const RecipeImage({
    required this.source,
    this.fit = BoxFit.cover,
    super.key,
  });

  final String source;
  final BoxFit fit;

  @override
  Widget build(BuildContext context) {
    if (source.startsWith('assets/')) {
      return Image.asset(
        source,
        fit: fit,
        errorBuilder: (_, __, ___) => const _ImageFallback(),
      );
    }

    return CachedNetworkImage(
      imageUrl: source,
      fit: fit,
      errorWidget: (_, __, ___) => const _ImageFallback(),
    );
  }
}

class _ImageFallback extends StatelessWidget {
  const _ImageFallback();

  @override
  Widget build(BuildContext context) => const ColoredBox(
        color: Color(0xFFE8EEE8),
        child: Center(child: Icon(Icons.local_drink, size: 64)),
      );
}
