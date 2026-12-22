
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
