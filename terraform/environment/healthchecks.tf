resource "aws_sns_topic" "health_check" {
  count    = local.environment.route53_health_checks_enabled ? 1 : 0
  name     = "${local.environment_name}-health-checks"
  provider = aws.us-east-1
}

data "pagerduty_vendor" "health_check_cloudwatch" {
  name = "Cloudwatch"
}

resource "pagerduty_service_integration" "health_check" {
  count   = local.environment.route53_health_checks_enabled ? 1 : 0
  name    = "Use an LPA ${local.environment_name} Health Checks"
  service = local.environment.pagerduty_service_id
  vendor  = data.pagerduty_vendor.health_check_cloudwatch.id
}

resource "aws_sns_topic_subscription" "health_check" {
  count                  = local.environment.route53_health_checks_enabled ? 1 : 0
  topic_arn              = aws_sns_topic.health_check[0].arn
  protocol               = "https"
  endpoint_auto_confirms = true
  endpoint               = "https://events.pagerduty.com/integration/${pagerduty_service_integration.health_check[count.index].integration_key}/enqueue"
  provider               = aws.us-east-1
}
