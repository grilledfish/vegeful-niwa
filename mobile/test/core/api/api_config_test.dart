import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/core/api/api_config.dart';

void main() {
  test('configured base URL is absolute', () {
    expect(Uri.parse(ApiConfig.baseUrl).hasAuthority, isTrue);
  });

  test('release validation accepts default HTTPS endpoint', () {
    expect(() => ApiConfig.validate(releaseMode: true), returnsNormally);
  });
}

