import 'dart:async';
import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:web_socket_channel/web_socket_channel.dart';
import '../api/api_client.dart';

class AdminNotificationService {
  AdminNotificationService._internal();
  static final AdminNotificationService instance = AdminNotificationService._internal();

  static const MethodChannel _channel = MethodChannel('com.laptech.admin/notifications');
  static const String _seenKey = 'notified_blog_draft_ids';

  WebSocketChannel? _wsChannel;
  StreamSubscription? _wsSub;
  Timer? _reconnectTimer;
  bool _isListening = false;

  final _eventController = StreamController<Map<String, dynamic>>.broadcast();
  Stream<Map<String, dynamic>> get events => _eventController.stream;

  Future<void> requestPermission() async {
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) return;
    try {
      await _channel.invokeMethod('requestPermission');
    } catch (_) {}
  }

  Future<void> showLocalNotification({
    required int id,
    required String title,
    required String body,
  }) async {
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) return;
    try {
      await _channel.invokeMethod('showNotification', {
        'id': id,
        'title': title,
        'body': body,
      });
    } catch (e) {
      debugPrint('Native notification call skipped: $e');
    }
  }

  /// Notify once per draft ID (persisted across restarts) so dashboard refreshes or Reverb triggers don't spam.
  Future<bool> notifyDraftIfNew({
    required int postId,
    required String title,
    required int minutesRemaining,
  }) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final seen = prefs.getStringList(_seenKey) ?? <String>[];
      final key = postId.toString();
      if (seen.contains(key)) return false;

      seen.add(key);
      if (seen.length > 50) {
        seen.removeRange(0, seen.length - 50);
      }
      await prefs.setStringList(_seenKey, seen);

      await showLocalNotification(
        id: 7000 + (postId % 1000),
        title: 'AI Blog Draft Ready ($minutesRemaining min countdown)',
        body: '"$title" will auto-publish in $minutesRemaining min unless you stop the countdown.',
      );
      return true;
    } catch (_) {
      return false;
    }
  }

  /// Maintain a lightweight Reverb listener on `admin-alerts` while the mobile admin app is open.
  void startListening() {
    if (_isListening) return;
    _isListening = true;
    _connectSocket();
  }

  void _connectSocket() {
    try {
      final base = ApiClient.instance.baseUrl;
      final uri = Uri.parse(base);
      final isSecure = uri.scheme == 'https';
      final wsScheme = isSecure ? 'wss' : 'ws';
      final wsHost = uri.host.isNotEmpty ? uri.host : '10.0.2.2';
      final wsPortPart = isSecure ? '' : ':8080';
      final wsUrl = '$wsScheme://$wsHost$wsPortPart/app/laptech-app-key?protocol=7&client=dart&version=1.0.0';

      _wsSub?.cancel();
      _wsChannel?.sink.close();
      _wsChannel = WebSocketChannel.connect(Uri.parse(wsUrl));

      _wsSub = _wsChannel!.stream.listen(
        (message) {
          try {
            final data = jsonDecode(message.toString());
            final eventName = data['event']?.toString() ?? '';

            if (eventName == 'pusher:connection_established') {
              _wsChannel?.sink.add(jsonEncode({
                'event': 'pusher:subscribe',
                'data': {'channel': 'admin-alerts'},
              }));
            } else if (eventName == 'blog.draft_ready' || eventName == '.blog.draft_ready') {
              final payload = data['data'] is String ? jsonDecode(data['data']) : data['data'];
              if (payload is Map) {
                final map = Map<String, dynamic>.from(payload);
                final postId = int.tryParse(map['post_id']?.toString() ?? '0') ?? 0;
                final title = map['title']?.toString() ?? 'New AI Blog Draft';
                final mins = int.tryParse(map['countdown_minutes']?.toString() ?? '60') ?? 60;
                notifyDraftIfNew(postId: postId, title: title, minutesRemaining: mins);
                _eventController.add({'type': 'blog.draft_ready', ...map});
              }
            } else if (eventName == 'blog.auto_published' || eventName == '.blog.auto_published') {
              final payload = data['data'] is String ? jsonDecode(data['data']) : data['data'];
              if (payload is Map) {
                _eventController.add({'type': 'blog.auto_published', ...Map<String, dynamic>.from(payload)});
              }
            }
          } catch (_) {}
        },
        onError: (_) => _scheduleReconnect(),
        onDone: () => _scheduleReconnect(),
      );
    } catch (_) {
      _scheduleReconnect();
    }
  }

  void _scheduleReconnect() {
    if (!_isListening) return;
    _reconnectTimer?.cancel();
    _reconnectTimer = Timer(const Duration(seconds: 15), _connectSocket);
  }

  void stopListening() {
    _isListening = false;
    _reconnectTimer?.cancel();
    _wsSub?.cancel();
    try {
      _wsChannel?.sink.close();
    } catch (_) {}
  }
}
