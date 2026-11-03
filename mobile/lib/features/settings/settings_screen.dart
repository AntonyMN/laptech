import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/theme/app_colors.dart';
import '../../core/utils/currency_formatter.dart';
import '../../core/utils/url_launcher_helper.dart';
import '../auth/auth_controller.dart';
import '../auth/login_screen.dart';
import '../blog/blog_controller.dart';
import '../blog/blog_screen.dart';
import '../common/laptech_url_launcher_sheet.dart';
import '../quotes/quotes_controller.dart';
import '../quotes/quotes_screen.dart';
import '../reports/analytics_report_screen.dart';
import 'profile_edit_dialog.dart';
import 'settings_controller.dart';

class SettingsScreen extends ConsumerStatefulWidget {
  const SettingsScreen({super.key});

  @override
  ConsumerState<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends ConsumerState<SettingsScreen> {
  final _serverUrlController = TextEditingController();
  bool _isTestingConnection = false;
  String? _testResult;

  // Gemini AI State
  final _geminiApiKeyController = TextEditingController();
  bool _hideGeminiKey = true;
  String _selectedContentModel = 'gemini-2.0-flash';
  String _selectedFallbackModel = 'gemini-1.5-flash';
  String _selectedImageModel = 'imagen-3.0-generate-002';
  List<String> _contentModels = ['gemini-2.0-flash', 'gemini-1.5-flash', 'gemini-1.5-pro'];
  List<String> _imageModels = ['imagen-3.0-generate-002', 'gemini-2.0-flash'];
  bool _isRefreshingModels = false;
  bool _isTestingGemini = false;
  String? _geminiTestResult;
  bool _geminiTestSuccess = false;

  @override
  void initState() {
    super.initState();
    _serverUrlController.text = ref.read(settingsControllerProvider).serverUrl;
    _loadGeminiSettings();
  }

  @override
  void dispose() {
    _serverUrlController.dispose();
    _geminiApiKeyController.dispose();
    super.dispose();
  }

  Future<void> _loadGeminiSettings() async {
    try {
      final repo = ref.read(settingsRepositoryProvider);
      final data = await repo.getGeminiSettings();
      if (mounted) {
        setState(() {
          _geminiApiKeyController.text = data['gemini_api_key']?.toString() ?? '';
          _selectedContentModel = data['gemini_content_model']?.toString() ?? 'gemini-2.0-flash';
          _selectedFallbackModel = data['gemini_fallback_model']?.toString() ?? 'gemini-1.5-flash';
          _selectedImageModel = data['gemini_image_model']?.toString() ?? 'imagen-3.0-generate-002';
          if (data['content_models'] is List) {
            _contentModels = (data['content_models'] as List).map((e) => e.toString()).toList();
          }
          if (data['image_models'] is List) {
            _imageModels = (data['image_models'] as List).map((e) => e.toString()).toList();
          }
        });
      }
    } catch (_) {}
  }

  Future<void> _refreshGeminiModels() async {
    setState(() => _isRefreshingModels = true);
    try {
      final repo = ref.read(settingsRepositoryProvider);
      final data = await repo.refreshGeminiModels();
      if (mounted) {
        setState(() {
          if (data['content_models'] is List) {
            _contentModels = (data['content_models'] as List).map((e) => e.toString()).toList();
          }
          if (data['image_models'] is List) {
            _imageModels = (data['image_models'] as List).map((e) => e.toString()).toList();
          }
          _isRefreshingModels = false;
        });
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(backgroundColor: AppColors.success, content: Text(data['message']?.toString() ?? 'Models refreshed from Google!')),
        );
      }
    } catch (e) {
      if (mounted) {
        setState(() => _isRefreshingModels = false);
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(backgroundColor: AppColors.danger, content: Text('Failed to refresh models: $e')),
        );
      }
    }
  }

  Future<void> _testGeminiConnection() async {
    setState(() {
      _isTestingGemini = true;
      _geminiTestResult = null;
    });

    try {
      final repo = ref.read(settingsRepositoryProvider);
      final res = await repo.testGeminiConnection();
      if (mounted) {
        setState(() {
          _isTestingGemini = false;
          _geminiTestSuccess = res['success'] == true;
          _geminiTestResult = res['message']?.toString() ?? 'Test completed';
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _isTestingGemini = false;
          _geminiTestSuccess = false;
          _geminiTestResult = 'Connection error: $e';
        });
      }
    }
  }

  Future<void> _saveGeminiSettings() async {
    try {
      final repo = ref.read(settingsRepositoryProvider);
      final res = await repo.updateGeminiSettings(
        apiKey: _geminiApiKeyController.text.trim(),
        contentModel: _selectedContentModel,
        fallbackModel: _selectedFallbackModel,
        imageModel: _selectedImageModel,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(backgroundColor: AppColors.success, content: Text(res['message']?.toString() ?? 'Gemini settings saved!')),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(backgroundColor: AppColors.danger, content: Text('Failed to save Gemini settings: $e')),
        );
      }
    }
  }

  Future<void> _testConnection() async {
    setState(() {
      _isTestingConnection = true;
      _testResult = null;
    });

    final success = await ref.read(settingsControllerProvider.notifier).testConnection(
          _serverUrlController.text.trim(),
        );

    if (mounted) {
      setState(() {
        _isTestingConnection = false;
        _testResult = success ? 'Connection verified! Server is reachable.' : 'Connection failed. Check host and port.';
      });
    }
  }

  Future<void> _handleLogout() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.darkSurface,
        title: const Text('Sign Out', style: TextStyle(color: Colors.white)),
        content: const Text('Are you sure you want to end your administrative session?',
            style: TextStyle(color: AppColors.darkMuted)),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: const Text('CANCEL'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: AppColors.danger),
            onPressed: () => Navigator.of(ctx).pop(true),
            child: const Text('SIGN OUT'),
          ),
        ],
      ),
    );

    if (confirmed == true && mounted) {
      await ref.read(authControllerProvider.notifier).logout();
      if (mounted) {
        Navigator.of(context).pushAndRemoveUntil(
          MaterialPageRoute(builder: (_) => const LoginScreen()),
          (route) => false,
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final settings = ref.watch(settingsControllerProvider);
    final user = ref.watch(authControllerProvider).user;

    return Scaffold(
      backgroundColor: AppColors.darkPage,
      appBar: AppBar(
        title: const Text('Settings & Profile'),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // Admin Profile Card
            if (user != null) ...[
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: AppColors.darkSurface,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(color: AppColors.darkBorder),
                ),
                child: Row(
                  children: [
                    Container(
                      width: 52,
                      height: 52,
                      decoration: BoxDecoration(
                        color: AppColors.primary.withValues(alpha: 0.2),
                        shape: BoxShape.circle,
                        border: Border.all(color: AppColors.primary, width: 2),
                      ),
                      child: Center(
                        child: Text(
                          user.name.isNotEmpty ? user.name.substring(0, 1).toUpperCase() : 'A',
                          style: const TextStyle(
                            fontFamily: 'Montserrat',
                            fontSize: 20,
                            fontWeight: FontWeight.bold,
                            color: AppColors.primaryBright,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Text(
                                user.name,
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.bold,
                                  fontSize: 15,
                                ),
                              ),
                              const SizedBox(width: 8),
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                decoration: BoxDecoration(
                                  color: AppColors.primary.withValues(alpha: 0.15),
                                  borderRadius: BorderRadius.circular(4),
                                ),
                                child: const Text(
                                  'ADMIN',
                                  style: TextStyle(
                                    color: AppColors.primaryBright,
                                    fontSize: 9,
                                    fontWeight: FontWeight.bold,
                                    letterSpacing: 1.0,
                                  ),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 2),
                          Text(user.email, style: const TextStyle(color: AppColors.darkMuted, fontSize: 12)),
                        ],
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.edit_outlined, color: AppColors.primary),
                      onPressed: () {
                        showDialog(
                          context: context,
                          builder: (_) => ProfileEditDialog(user: user),
                        );
                      },
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 20),
            ],

            // Section: Laptech.co.ke URL Launcher
            _buildSectionHeader('LAPTECH.CO.KE WEB PORTAL LAUNCHER', Icons.rocket_launch_outlined),
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.darkSurface,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.primary.withValues(alpha: 0.35)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.all(8),
                        decoration: BoxDecoration(
                          color: AppColors.primary.withValues(alpha: 0.15),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: const Icon(Icons.language, color: AppColors.primaryBright, size: 20),
                      ),
                      const SizedBox(width: 12),
                      const Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Web Portal & Storefront Launcher',
                              style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 13),
                            ),
                            Text(
                              'Seamless browser routing for laptech.co.ke',
                              style: TextStyle(color: AppColors.darkMuted, fontSize: 11),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          style: OutlinedButton.styleFrom(
                            side: const BorderSide(color: AppColors.primary),
                            foregroundColor: AppColors.primaryBright,
                            padding: const EdgeInsets.symmetric(vertical: 10),
                          ),
                          icon: const Icon(Icons.storefront, size: 16),
                          label: const Text('LIVE STORE', style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
                          onPressed: () => LaptechUrlLauncher.launchLiveWebsite(context: context),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: ElevatedButton.icon(
                          style: ElevatedButton.styleFrom(
                            backgroundColor: AppColors.primary,
                            foregroundColor: Colors.black,
                            padding: const EdgeInsets.symmetric(vertical: 10),
                          ),
                          icon: const Icon(Icons.admin_panel_settings, size: 16),
                          label: const Text('WEB ADMIN', style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
                          onPressed: () => LaptechUrlLauncher.launchWebAdmin('/admin/dashboard', context: context),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  SizedBox(
                    width: double.infinity,
                    child: TextButton.icon(
                      icon: const Icon(Icons.tune, size: 14, color: AppColors.darkMuted),
                      label: const Text('CUSTOM ROUTE LAUNCHER', style: TextStyle(color: AppColors.darkMuted, fontSize: 11, fontWeight: FontWeight.bold)),
                      onPressed: () => LaptechUrlLauncherSheet.show(context),
                    ),
                  ),
                ],
              ),
            ),

            const SizedBox(height: 20),

            // Section: Content & Operations Management (Quotes, Blog, Analytics & Report)
            _buildSectionHeader('CONTENT & OPERATIONS MANAGEMENT', Icons.business_center_outlined),
            const SizedBox(height: 10),
            Container(
              decoration: BoxDecoration(
                color: AppColors.darkSurface,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.darkBorder),
              ),
              child: Column(
                children: [
                  // Quotes Management
                  _buildManagementTile(
                    title: 'Quotes Management',
                    subtitle: 'Review client quote inquiries, pricing & reachout',
                    icon: Icons.request_quote_outlined,
                    iconColor: AppColors.warning,
                    badge: ref.watch(quotesControllerProvider).pendingCount > 0
                        ? '${ref.watch(quotesControllerProvider).pendingCount} PENDING'
                        : '${ref.watch(quotesControllerProvider).totalCount} INQUIRIES',
                    badgeColor: ref.watch(quotesControllerProvider).pendingCount > 0 ? AppColors.warning : AppColors.primary,
                    onTap: () {
                      Navigator.of(context).push(
                        MaterialPageRoute(builder: (_) => const QuotesScreen()),
                      );
                    },
                  ),
                  const Divider(color: AppColors.darkBorder, height: 1),

                  // Blog Articles
                  _buildManagementTile(
                    title: 'Blog Articles',
                    subtitle: 'Publish tech guides, server specs & IT articles',
                    icon: Icons.article_outlined,
                    iconColor: AppColors.primary,
                    badge: '${ref.watch(blogControllerProvider).totalCount} ARTICLES',
                    badgeColor: AppColors.primary,
                    onTap: () {
                      Navigator.of(context).push(
                        MaterialPageRoute(builder: (_) => const BlogScreen()),
                      );
                    },
                  ),
                  const Divider(color: AppColors.darkBorder, height: 1),

                  // Analytics and Report
                  _buildManagementTile(
                    title: 'Analytics and Report',
                    subtitle: 'Revenue, fulfillment rates, inventory valuation & health',
                    icon: Icons.analytics_outlined,
                    iconColor: AppColors.success,
                    badge: 'EXECUTIVE',
                    badgeColor: AppColors.success,
                    onTap: () {
                      Navigator.of(context).push(
                        MaterialPageRoute(builder: (_) => const AnalyticsReportScreen()),
                      );
                    },
                  ),
                ],
              ),
            ),

            const SizedBox(height: 20),

            // Section: Server Endpoint Configuration
            _buildSectionHeader('API SERVER CONFIGURATION', Icons.dns_outlined),
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.darkSurface,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.darkBorder),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Backend Host Endpoint', style: TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 4),
                  const Text('Configure API gateway URL for development or production.', style: TextStyle(color: AppColors.darkMuted, fontSize: 11)),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: _serverUrlController,
                    style: const TextStyle(color: Colors.white, fontSize: 13),
                    decoration: const InputDecoration(
                      isDense: true,
                      hintText: 'http://127.0.0.1:8000',
                    ),
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      ElevatedButton(
                        onPressed: () async {
                          final messenger = ScaffoldMessenger.of(context);
                          await ref.read(settingsControllerProvider.notifier).updateServerUrl(_serverUrlController.text.trim());
                          if (mounted) {
                            messenger.showSnackBar(
                              const SnackBar(backgroundColor: AppColors.success, content: Text('Server URL updated')),
                            );
                          }
                        },
                        child: const Text('APPLY'),
                      ),
                      const SizedBox(width: 8),
                      OutlinedButton(
                        onPressed: _isTestingConnection ? null : _testConnection,
                        child: _isTestingConnection
                            ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2))
                            : const Text('TEST PING'),
                      ),
                    ],
                  ),
                  if (_testResult != null) ...[
                    const SizedBox(height: 10),
                    Text(
                      _testResult!,
                      style: TextStyle(
                        fontSize: 12,
                        color: _testResult!.contains('verified') ? AppColors.success : AppColors.danger,
                      ),
                    ),
                  ],
                ],
              ),
            ),

            const SizedBox(height: 20),

            // Section: Google Gemini AI Configuration
            _buildSectionHeader('GOOGLE GEMINI AI CONFIGURATION', Icons.auto_awesome),
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.darkSurface,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.darkBorder),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Google Gemini API Key', style: TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 4),
                  const Text('Secret API key used to generate product catalogs, descriptions, and studio renders.', style: TextStyle(color: AppColors.darkMuted, fontSize: 11)),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: _geminiApiKeyController,
                    obscureText: _hideGeminiKey,
                    style: const TextStyle(color: Colors.white, fontSize: 13),
                    decoration: InputDecoration(
                      isDense: true,
                      hintText: 'AIzaSy...',
                      suffixIcon: IconButton(
                        icon: Icon(_hideGeminiKey ? Icons.visibility_off : Icons.visibility, size: 18, color: AppColors.darkMuted),
                        onPressed: () => setState(() => _hideGeminiKey = !_hideGeminiKey),
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),

                  // Model Selection & Refresh Row
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('AI Models Selection', style: TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600)),
                      TextButton.icon(
                        onPressed: _isRefreshingModels ? null : _refreshGeminiModels,
                        icon: _isRefreshingModels
                            ? const SizedBox(width: 12, height: 12, child: CircularProgressIndicator(strokeWidth: 2, color: AppColors.primary))
                            : const Icon(Icons.refresh, size: 14),
                        label: const Text('Refresh from Google', style: TextStyle(fontSize: 11)),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),

                  // Primary Content Model Dropdown
                  DropdownButtonFormField<String>(
                    initialValue: _contentModels.contains(_selectedContentModel) ? _selectedContentModel : (_contentModels.isNotEmpty ? _contentModels.first : null),
                    dropdownColor: AppColors.darkSurface,
                    style: const TextStyle(color: Colors.white, fontSize: 12),
                    decoration: const InputDecoration(
                      isDense: true,
                      labelText: 'Primary Content Model (Low-Latency)',
                    ),
                    items: _contentModels
                        .map((m) => DropdownMenuItem(value: m, child: Text(m)))
                        .toList(),
                    onChanged: (val) {
                      if (val != null) setState(() => _selectedContentModel = val);
                    },
                  ),
                  const SizedBox(height: 12),

                  // Fallback Content Model Dropdown
                  DropdownButtonFormField<String>(
                    initialValue: _contentModels.contains(_selectedFallbackModel) ? _selectedFallbackModel : (_contentModels.isNotEmpty ? _contentModels.first : null),
                    dropdownColor: AppColors.darkSurface,
                    style: const TextStyle(color: Colors.white, fontSize: 12),
                    decoration: const InputDecoration(
                      isDense: true,
                      labelText: 'Fallback Content Model',
                    ),
                    items: _contentModels
                        .map((m) => DropdownMenuItem(value: m, child: Text(m)))
                        .toList(),
                    onChanged: (val) {
                      if (val != null) setState(() => _selectedFallbackModel = val);
                    },
                  ),
                  const SizedBox(height: 12),

                  // Image Generation Model Dropdown
                  DropdownButtonFormField<String>(
                    initialValue: _imageModels.contains(_selectedImageModel) ? _selectedImageModel : (_imageModels.isNotEmpty ? _imageModels.first : null),
                    dropdownColor: AppColors.darkSurface,
                    style: const TextStyle(color: Colors.white, fontSize: 12),
                    decoration: const InputDecoration(
                      isDense: true,
                      labelText: 'Image Generation Model (Imagen / Studio)',
                    ),
                    items: _imageModels
                        .map((m) => DropdownMenuItem(value: m, child: Text(m)))
                        .toList(),
                    onChanged: (val) {
                      if (val != null) setState(() => _selectedImageModel = val);
                    },
                  ),
                  const SizedBox(height: 16),

                  Row(
                    children: [
                      ElevatedButton.icon(
                        onPressed: _saveGeminiSettings,
                        icon: const Icon(Icons.save, size: 16),
                        label: const Text('SAVE AI SETTINGS'),
                      ),
                      const SizedBox(width: 8),
                      OutlinedButton.icon(
                        onPressed: _isTestingGemini ? null : _testGeminiConnection,
                        icon: _isTestingGemini
                            ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2))
                            : const Icon(Icons.speed, size: 16),
                        label: const Text('TEST API KEY'),
                      ),
                    ],
                  ),
                  if (_geminiTestResult != null) ...[
                    const SizedBox(height: 10),
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: (_geminiTestSuccess ? AppColors.success : AppColors.danger).withAlpha(30),
                        borderRadius: BorderRadius.circular(8),
                        border: Border.all(color: (_geminiTestSuccess ? AppColors.success : AppColors.danger).withAlpha(100)),
                      ),
                      child: Row(
                        children: [
                          Icon(
                            _geminiTestSuccess ? Icons.check_circle : Icons.error,
                            size: 16,
                            color: _geminiTestSuccess ? AppColors.success : AppColors.danger,
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              _geminiTestResult!,
                              style: TextStyle(
                                fontSize: 12,
                                color: _geminiTestSuccess ? AppColors.success : AppColors.danger,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ],
              ),
            ),

            const SizedBox(height: 20),

            // Section: Local SQLite & Offline Sync
            _buildSectionHeader('SQLITE OFFLINE CACHE & SYNC', Icons.storage_outlined),
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.darkSurface,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.darkBorder),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('Last Synchronized', style: TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600)),
                          const SizedBox(height: 2),
                          Text(
                            settings.lastSyncTime != null ? CurrencyFormatter.formatDate(settings.lastSyncTime!.toIso8601String()) : 'Not synced yet',
                            style: const TextStyle(color: AppColors.darkMuted, fontSize: 11),
                          ),
                        ],
                      ),
                      ElevatedButton.icon(
                        onPressed: settings.isSyncing
                            ? null
                            : () async {
                                final messenger = ScaffoldMessenger.of(context);
                                await ref.read(settingsControllerProvider.notifier).syncAll();
                                if (mounted) {
                                  messenger.showSnackBar(
                                    const SnackBar(backgroundColor: AppColors.success, content: Text('Full cache refreshed from server!')),
                                  );
                                }
                              },
                        icon: settings.isSyncing
                            ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                            : const Icon(Icons.sync, size: 16),
                        label: const Text('SYNC NOW'),
                      ),
                    ],
                  ),
                  const Divider(color: AppColors.darkBorder, height: 24),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('Clear Local SQLite Cache', style: TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600)),
                          Text('Wipes offline copy of catalog, orders, and stats', style: TextStyle(color: AppColors.darkMuted, fontSize: 11)),
                        ],
                      ),
                      OutlinedButton(
                        style: OutlinedButton.styleFrom(foregroundColor: AppColors.warning),
                        onPressed: () async {
                          final messenger = ScaffoldMessenger.of(context);
                          await ref.read(settingsControllerProvider.notifier).clearLocalCache();
                          if (mounted) {
                            messenger.showSnackBar(
                              const SnackBar(content: Text('Local SQLite cache cleared.')),
                            );
                          }
                        },
                        child: const Text('CLEAR'),
                      ),
                    ],
                  ),
                ],
              ),
            ),

            const SizedBox(height: 20),

            // Section: Appearance & System Info
            _buildSectionHeader('SYSTEM & PREFERENCES', Icons.info_outline),
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.darkSurface,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.darkBorder),
              ),
              child: Column(
                children: [
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    activeThumbColor: AppColors.primary,
                    title: const Text('Dark Mode Appearance', style: TextStyle(color: Colors.white, fontSize: 13)),
                    subtitle: const Text('Laptech signature high-contrast dark theme', style: TextStyle(color: AppColors.darkMuted, fontSize: 11)),
                    value: settings.isDarkMode,
                    onChanged: (val) {
                      ref.read(settingsControllerProvider.notifier).toggleTheme(val);
                    },
                  ),
                  const Divider(color: AppColors.darkBorder, height: 20),
                  _buildSystemInfoRow('App Name', settings.systemInfo?['app_name'] ?? 'Laptech Admin Mobile'),
                  _buildSystemInfoRow('Platform Version', '1.0.0+1 (Stable)'),
                  _buildSystemInfoRow('API Gateway Version', settings.systemInfo?['api_version'] ?? 'v1'),
                  _buildSystemInfoRow('Laravel Backend', settings.systemInfo?['laravel_version'] ?? '13.x'),
                  _buildSystemInfoRow('PHP Runtime', settings.systemInfo?['php_version'] ?? '8.3'),
                  _buildSystemInfoRow('MySQL Connection', settings.systemInfo?['database_connected'] == true ? 'Connected (Active)' : 'Unknown'),
                ],
              ),
            ),

            const SizedBox(height: 28),

            // Sign Out Button
            SizedBox(
              height: 50,
              child: ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.darkSurfaceMuted,
                  foregroundColor: AppColors.danger,
                  side: const BorderSide(color: AppColors.danger),
                ),
                icon: const Icon(Icons.logout, size: 18),
                label: const Text('SIGN OUT', style: TextStyle(fontWeight: FontWeight.bold, letterSpacing: 1.0)),
                onPressed: _handleLogout,
              ),
            ),

            const SizedBox(height: 36),
          ],
        ),
      ),
    );
  }

  Widget _buildSectionHeader(String title, IconData icon) {
    return Row(
      children: [
        Icon(icon, size: 16, color: AppColors.primary),
        const SizedBox(width: 8),
        Text(
          title,
          style: const TextStyle(
            fontFamily: 'Montserrat',
            fontSize: 12,
            fontWeight: FontWeight.bold,
            letterSpacing: 1.2,
            color: Colors.white,
          ),
        ),
      ],
    );
  }

  Widget _buildSystemInfoRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: const TextStyle(color: AppColors.darkMuted, fontSize: 12)),
          Text(value, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }

  Widget _buildManagementTile({
    required String title,
    required String subtitle,
    required IconData icon,
    required Color iconColor,
    required String badge,
    required Color badgeColor,
    required VoidCallback onTap,
  }) {
    return ListTile(
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      leading: Container(
        padding: const EdgeInsets.all(10),
        decoration: BoxDecoration(
          color: iconColor.withValues(alpha: 0.15),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Icon(icon, color: iconColor, size: 20),
      ),
      title: Row(
        children: [
          Expanded(
            child: Text(
              title,
              style: const TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.bold,
                fontSize: 13,
              ),
            ),
          ),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
            decoration: BoxDecoration(
              color: badgeColor.withValues(alpha: 0.15),
              borderRadius: BorderRadius.circular(6),
              border: Border.all(color: badgeColor.withValues(alpha: 0.5)),
            ),
            child: Text(
              badge,
              style: TextStyle(
                color: badgeColor,
                fontSize: 9,
                fontWeight: FontWeight.bold,
                letterSpacing: 0.5,
              ),
            ),
          ),
        ],
      ),
      subtitle: Padding(
        padding: const EdgeInsets.only(top: 3),
        child: Text(
          subtitle,
          style: const TextStyle(color: AppColors.darkMuted, fontSize: 11),
        ),
      ),
      trailing: const Icon(Icons.chevron_right, color: AppColors.darkMuted, size: 18),
      onTap: onTap,
    );
  }
}
