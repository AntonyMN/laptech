import 'dart:async';
import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:web_socket_channel/web_socket_channel.dart';
import '../api/api_client.dart';
import '../api/api_endpoints.dart';

class AiTaskProgress {
  final int progress;
  final String statusMessage;
  final String status;
  final Map<String, dynamic>? result;
  final String? error;

  AiTaskProgress({
    required this.progress,
    required this.statusMessage,
    required this.status,
    this.result,
    this.error,
  });

  bool get isCompleted => status == 'completed';
  bool get isFailed => status == 'failed';
}

class AiTaskService {
  static final AiTaskService instance = AiTaskService._internal();
  AiTaskService._internal();

  /// Wait for an AI task to complete with progress updates via Reverb WebSocket + HTTP polling fallback.
  Future<Map<String, dynamic>> waitForTask({
    required String taskId,
    Function(int progress, String message)? onProgress,
  }) async {
    final completer = Completer<Map<String, dynamic>>();
    Timer? pollTimer;
    WebSocketChannel? wsChannel;
    bool isDone = false;

    void cleanup() {
      if (isDone) return;
      isDone = true;
      pollTimer?.cancel();
      try {
        wsChannel?.sink.close();
      } catch (_) {}
    }

    void handleSuccess(Map<String, dynamic> result) {
      if (!completer.isCompleted) {
        cleanup();
        completer.complete(result);
      }
    }

    void handleFailure(String errorMsg) {
      if (!completer.isCompleted) {
        cleanup();
        completer.completeError(Exception(errorMsg));
      }
    }

    // 1. Attempt WebSocket connection to Laravel Reverb
    try {
      final base = ApiClient.instance.baseUrl;
      final uri = Uri.parse(base);
      final isSecure = uri.scheme == 'https';
      final wsScheme = isSecure ? 'wss' : 'ws';
      final wsHost = uri.host.isNotEmpty ? uri.host : '10.0.2.2';
      // On HTTPS production, standard SSL port 443 is reverse-proxied by Nginx at /app without custom port
      final wsPortPart = isSecure ? '' : ':8080';
      final wsUrl = '$wsScheme://$wsHost$wsPortPart/app/laptech-app-key?protocol=7&client=dart&version=1.0.0';

      wsChannel = WebSocketChannel.connect(Uri.parse(wsUrl));

      wsChannel.stream.listen((message) {
        try {
          final data = jsonDecode(message.toString());
          final event = data['event'];

          if (event == 'pusher:connection_established') {
            // Subscribe to task channel
            wsChannel?.sink.add(jsonEncode({
              'event': 'pusher:subscribe',
              'data': {
                'channel': 'ai-tasks.$taskId',
              }
            }));
          } else if (event == '.progress.updated' || event == 'progress.updated') {
            final payload = data['data'] is String ? jsonDecode(data['data']) : data['data'];
            final p = payload['progress'] is int ? payload['progress'] as int : int.tryParse(payload['progress']?.toString() ?? '0') ?? 0;
            final msg = payload['status_message']?.toString() ?? 'Processing...';
            onProgress?.call(p, msg);
          } else if (event == '.task.completed' || event == 'task.completed') {
            final payload = data['data'] is String ? jsonDecode(data['data']) : data['data'];
            final status = payload['status']?.toString();
            if (status == 'completed') {
              handleSuccess(Map<String, dynamic>.from(payload['result'] ?? {}));
            } else {
              handleFailure(payload['error']?.toString() ?? 'AI processing failed.');
            }
          }
        } catch (e) {
          debugPrint('Reverb WebSocket stream parse error: $e');
        }
      }, onError: (err) {
        debugPrint('Reverb WebSocket connection error: $err');
      });
    } catch (e) {
      debugPrint('Reverb WebSocket init error: $e');
    }

    // 2. Continuous HTTP Polling safety fallback (every 2 seconds)
    pollTimer = Timer.periodic(const Duration(seconds: 2), (timer) async {
      if (isDone) {
        timer.cancel();
        return;
      }

      try {
        final res = await ApiClient.instance.dio.get('${ApiEndpoints.aiTasks}/$taskId');
        if (res.data != null && res.data is Map) {
          final data = Map<String, dynamic>.from(res.data);
          final status = data['status']?.toString();
          final progress = data['progress'] is int ? data['progress'] as int : int.tryParse(data['progress']?.toString() ?? '0') ?? 0;
          final statusMsg = data['status_message']?.toString() ?? 'Processing...';

          onProgress?.call(progress, statusMsg);

          if (status == 'completed') {
            timer.cancel();
            handleSuccess(Map<String, dynamic>.from(data['result'] ?? {}));
          } else if (status == 'failed') {
            timer.cancel();
            handleFailure(data['error']?.toString() ?? 'AI task failed.');
          }
        }
      } catch (e) {
        debugPrint('AI polling check error: $e');
      }
    });

    // 3. Safety timeout after 2 minutes
    Future.delayed(const Duration(seconds: 120), () {
      if (!completer.isCompleted) {
        handleFailure('Task timed out after 2 minutes. Please check server queues.');
      }
    });

    return completer.future;
  }
}

