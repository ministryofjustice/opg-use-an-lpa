
resource "aws_cloudwatch_query_definition" "alarm_health_check_service" {
  name            = "${var.environment_name}_alarms/health_check_service"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]
  query_string    = <<-EOF
    fields @timestamp, service_name, status, request_time
    | filter request like "/health-check/service"
    | filter http_user_agent like "Amazon-Route53-Health-Check-Service"
    | sort @timestamp desc
  EOF
  provider        = aws.region
}

resource "aws_cloudwatch_query_definition" "alarm_health_check_dependencies" {
  name            = "${var.environment_name}_alarms/health_check_dependencies"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]
  query_string    = <<-EOF
    fields @timestamp, service_name, status, request_time
    | filter request like "/health-check/dependencies"
    | filter http_user_agent like "Amazon-Route53-Health-Check-Service"
    | sort @timestamp desc
  EOF
  provider        = aws.region
}

resource "aws_cloudwatch_query_definition" "alarm_5xx_responses" {
  for_each        = toset(["actor", "viewer", "api"])
  name            = "${var.environment_name}_alarms/${each.key}_5xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    fields @timestamp, request, status, request_id, @logStream
    | filter @logStream like "${each.key}-web"
    | filter status like /^5/
    | sort @timestamp desc
  EOF

  provider = aws.region
}

resource "aws_cloudwatch_query_definition" "alarm_4xx_responses" {
  for_each        = toset(["actor", "viewer"])
  name            = "${var.environment_name}_alarms/${each.key}_4xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    fields @timestamp, request, status, request_id, @logStream
    | filter @logStream like "${each.key}-web"
    | filter status like /^4/
    | sort @timestamp desc
  EOF

  provider = aws.region
}

resource "aws_cloudwatch_query_definition" "alarm_events" {
  for_each = {
    account_deleted         = "ACCOUNT_DELETED"
    download_summary        = "DOWNLOAD_SUMMARY"
    onelogin_unavailable    = "AUTH_ONELOGIN_NOT_AVAILABLE"
    share_code_not_found    = "VIEW_LPA_SHARE_CODE_NOT_FOUND"
    unexpected_lpa_api_data = "UNEXPECTED_DATA_LPA_API_RESPONSE"
  }

  name            = "${var.environment_name}_alarms/${each.key}"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    fields @timestamp, message, context.event_code, @logStream, @message
    | filter context.event_code = "${each.value}"
    | sort @timestamp desc
  EOF

  provider = aws.region
}

resource "aws_cloudwatch_query_definition" "alarm_viewer_rate_limit" {
  name            = "${var.environment_name}_alarms/viewer_rate_limit"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    fields @timestamp, message, context.code, context.message, @logStream, @message
    | filter context.code = "429" and context.message like /^viewer_code_failure/
    | sort @timestamp desc
  EOF

  provider = aws.region
}
