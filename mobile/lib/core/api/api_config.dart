class ApiConfig {
  const ApiConfig._();

  static const environment = String.fromEnvironment(
    'APP_ENV',
    defaultValue: 'development',
  );

  static const useDemo = bool.fromEnvironment('USE_DEMO', defaultValue: true);

  static const baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://localhost/api/v1/mobile',
  );

  static const productionHost = String.fromEnvironment('PRODUCTION_API_HOST');

  static void validate({
    bool releaseMode = const bool.fromEnvironment('dart.vm.product'),
  }) {
    final uri = Uri.tryParse(baseUrl);
    if (uri == null || !uri.hasAuthority) {
      throw StateError('API_BASE_URL must be an absolute URL.');
    }
    if (releaseMode && uri.scheme != 'https') {
      throw StateError('Release API_BASE_URL must use HTTPS.');
    }
    if (environment == 'production' && useDemo) {
      throw StateError('Demo repositories are not allowed in production.');
    }
    if (environment == 'production' && productionHost.isEmpty) {
      throw StateError('PRODUCTION_API_HOST is required in production.');
    }
    if (environment == 'production' && uri.host != productionHost) {
      throw StateError('Production API_BASE_URL must use PRODUCTION_API_HOST.');
    }
    if (!const {'development', 'staging', 'production'}.contains(environment)) {
      throw StateError('APP_ENV must be development, staging, or production.');
    }
  }
}
