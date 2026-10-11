class ApiConfig {
  const ApiConfig._();

  static const baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://localhost/api/v1/mobile',
  );

  static void validate({
    bool releaseMode = const bool.fromEnvironment('dart.vm.product'),
  }) {
    final uri = Uri.tryParse(baseUrl);
    if (uri == null || !uri.hasAuthority) {
      throw StateError('API_BASE_URL must be an absolute URL.');
    }
    if (releaseMode && uri.scheme != 'https') {
      throw StateError('Production API_BASE_URL must use HTTPS.');
    }
  }
}
