
resource "aws_cloudwatch_query_definition" "alarm_health_check_service" {
  name         = "${local.environment_name}_alarms/health_check_service"
  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, service_name, status, request_time
    | filter request like "/health-check/service"
    | filter http_user_agent like "Amazon-Route53-Health-Check-Service"
    | sort @timestamp desc
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_health_check_dependencies" {
  name         = "${local.environment_name}_alarms/health_check_dependencies"
  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, service_name, status, request_time
    | filter request like "/health-check/dependencies"
    | filter http_user_agent like "Amazon-Route53-Health-Check-Service"
    | sort @timestamp desc
  EOF
}
