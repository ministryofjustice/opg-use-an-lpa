resource "aws_route53_health_check" "this" {
  count             = var.create_health_check ? 1 : 0
  fqdn              = var.health_check_fqdn
  resource_path     = "/health-check/service"
  reference_name    = "${substr(var.environment_name, 0, 20)}-${var.service_name}"
  port              = 443
  type              = "HTTPS"
  failure_threshold = 1
  request_interval  = 30
  measure_latency   = true
  regions           = ["us-east-1", "eu-west-1", "us-west-2"]

  provider = aws.us-east-1
}

resource "aws_cloudwatch_metric_alarm" "this" {
  count               = local.create_alarm ? 1 : 0
  alarm_description   = "${var.environment_name} ${var.service_name} service health check. Check ${var.environment_name}_alarms/health_check_service in cloudwatch log analytics"
  alarm_name          = "${var.environment_name}-${var.service_name}-service-healthcheck-alarm"
  actions_enabled     = var.health_check_sns_topic != null
  alarm_actions       = compact([var.health_check_sns_topic, local.extended_support_sns_topic_arn])
  ok_actions          = compact([var.health_check_sns_topic, local.extended_support_sns_topic_arn])
  comparison_operator = "LessThanThreshold"
  datapoints_to_alarm = 3
  evaluation_periods  = 5
  metric_name         = "HealthCheckStatus"
  namespace           = "AWS/Route53"
  period              = 60
  statistic           = "Minimum"
  threshold           = 1
  dimensions = {
    HealthCheckId = aws_route53_health_check.this[0].id
  }

  provider = aws.us-east-1
}

resource "aws_route53_health_check" "dependencies_health_check" {
  count             = local.create_alarm ? 1 : 0
  fqdn              = var.health_check_fqdn
  resource_path     = "/health-check/dependencies"
  reference_name    = "${substr(var.environment_name, 0, 15)}-${var.service_name}-deps"
  port              = 443
  type              = "HTTPS"
  failure_threshold = 1
  request_interval  = 30
  measure_latency   = true
  regions           = ["us-east-1", "eu-west-1", "us-west-2"]

  provider = aws.us-east-1
}

resource "aws_cloudwatch_metric_alarm" "dependencies_health_check" {
  count               = local.create_alarm ? 1 : 0
  alarm_description   = "${var.environment_name} ${var.service_name} dependencies health check. Check ${var.environment_name}_alarms/health_check_dependencies in cloudwatch log analytics"
  alarm_name          = "${var.environment_name}-${var.service_name}-dependencies-healthcheck-alarm"
  actions_enabled     = var.health_check_sns_topic != null
  alarm_actions       = compact([var.health_check_sns_topic, local.extended_support_sns_topic_arn])
  ok_actions          = compact([var.health_check_sns_topic, local.extended_support_sns_topic_arn])
  comparison_operator = "LessThanThreshold"
  datapoints_to_alarm = 3
  evaluation_periods  = 5
  metric_name         = "HealthCheckStatus"
  namespace           = "AWS/Route53"
  period              = 60
  statistic           = "Minimum"
  threshold           = 1
  dimensions = {
    HealthCheckId = aws_route53_health_check.dependencies_health_check[0].id
  }

  provider = aws.us-east-1
}

data "aws_sns_topic" "extended_support" {
  name     = "extended-support-sns-topic"
  provider = aws.us-east-1
}

locals {
  extended_support_sns_topic_arn = var.extended_support_alerts_enabled ? data.aws_sns_topic.extended_support.arn : null
}
