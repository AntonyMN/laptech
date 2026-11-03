class ApiEndpoints {
  // Production Base URL: https://laptech.co.ke/api
  // Local Development: http://127.0.0.1:8000/api (Desktop) / http://10.0.2.2:8000/api (Emulator)
  static const String defaultBaseUrl = 'https://laptech.co.ke/api';
  static const String androidEmulatorBaseUrl = 'http://10.0.2.2:8000/api';

  static const String login = '/v1/login';
  static const String user = '/v1/user';
  static const String profile = '/v1/profile';
  static const String logout = '/v1/logout';

  static const String dashboard = '/v1/dashboard';

  static const String products = '/v1/products';
  static const String categories = '/v1/categories';
  static const String toggleProductMarket = '/v1/products/{id}/toggle-market';

  // AI Product Automation
  static const String aiGenerateBatch = '/v1/products/ai/generate-batch';
  static const String aiTasks = '/v1/products/ai/tasks';
  static const String aiCommitBatch = '/v1/products/ai/commit-batch';
  static const String aiBulkEdit = '/v1/products/ai/bulk-edit';
  static const String aiCommitBulkEdit = '/v1/products/ai/commit-bulk-edit';
  static const String aiRegenerateImage = '/v1/products/ai/regenerate-image';
  static const String aiRegenerateContent = '/v1/products/ai/regenerate-content';

  static const String orders = '/v1/orders';
  static const String orderStats = '/v1/orders/stats';

  static const String services = '/v1/services';
  static const String serviceCategories = '/v1/service-categories';

  static const String settings = '/v1/settings';
  static const String clearCache = '/v1/cache/clear';
  static const String geminiSettings = '/v1/settings/gemini';
  static const String refreshGeminiModels = '/v1/settings/gemini/refresh-models';
  static const String testGemini = '/v1/settings/gemini/test';

  static const String quotes = '/v1/quotes';
  static const String blogPosts = '/v1/blog-posts';
  static const String blogCategories = '/v1/blog-categories';
  static const String reportSummary = '/v1/reports/summary';
}
