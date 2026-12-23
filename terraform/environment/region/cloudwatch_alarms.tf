resource "aws_cloudwatch_metric_alarm" "viewer_5xx_errors" {
  count               = !var.shared_load_balancers_enabled ? 1 : 0
  actions_enabled     = true
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  alarm_description   = "5XX errors returned to viewer users for ${var.environment_name}. Check the ${aws_cloudwatch_query_definition.alarm_5xx_responses["viewer"].name} saved query in CloudWatch Logs Insights."
  alarm_name          = "${var.environment_name} viewer 5XX errors"
  comparison_operator = "GreaterThanThreshold"
  datapoints_to_alarm = 2
  dimensions = {
    "LoadBalancer" = trimprefix(split(":", aws_lb.viewer[0].arn)[5], "loadbalancer/")
  }
  evaluation_periods        = 2
  insufficient_data_actions = []
  metric_name               = "HTTPCode_Target_5XX_Count"
  namespace                 = "AWS/ApplicationELB"
  ok_actions                = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  period                    = 60
  statistic                 = "Sum"
  tags                      = {}
  threshold                 = 2
  treat_missing_data        = "notBreaching"

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "actor_5xx_errors" {
  count               = !var.shared_load_balancers_enabled ? 1 : 0
  actions_enabled     = true
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  alarm_description   = "5XX errors returned to actor users for ${var.environment_name}. Check the ${aws_cloudwatch_query_definition.alarm_5xx_responses["actor"].name} saved query in CloudWatch Logs Insights."
  alarm_name          = "${var.environment_name} actor 5XX errors"
  comparison_operator = "GreaterThanThreshold"
  datapoints_to_alarm = 2
  dimensions = {
    "LoadBalancer" = trimprefix(split(":", aws_lb.use[0].arn)[5], "loadbalancer/")
  }
  evaluation_periods        = 2
  insufficient_data_actions = []
  metric_name               = "HTTPCode_Target_5XX_Count"
  namespace                 = "AWS/ApplicationELB"
  ok_actions                = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  period                    = 60
  statistic                 = "Sum"
  tags                      = {}
  threshold                 = 2
  treat_missing_data        = "notBreaching"

  provider = aws.region
}

# 4XX anomaly alarms
resource "aws_cloudwatch_metric_alarm" "viewer_4xx_anomaly" {
  count               = !var.shared_load_balancers_enabled ? 1 : 0
  actions_enabled     = false
  alarm_description   = "Anomaly detection for 4XX errors returned to viewer users in ${var.environment_name}. Check the ${aws_cloudwatch_query_definition.alarm_4xx_responses["viewer"].name} saved query in CloudWatch Logs Insights."
  alarm_name          = "${var.environment_name} viewer 4XX anomaly"
  datapoints_to_alarm = 2
  evaluation_periods  = 2
  threshold_metric_id = "ad1"
  comparison_operator = "GreaterThanUpperThreshold"

  insufficient_data_actions = []
  treat_missing_data        = "notBreaching"

  alarm_actions = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions    = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  metric_query {
    id          = "ad1"
    expression  = "ANOMALY_DETECTION_BAND(m1, 4)"
    label       = "4XX anomaly detection band"
    return_data = true
  }
  metric_query {
    id          = "m1"
    return_data = true
    metric {
      metric_name = "HTTPCode_Target_4XX_Count"
      namespace   = "AWS/ApplicationELB"
      period      = 60
      stat        = "Sum"
      dimensions = {
        "LoadBalancer" = trimprefix(split(":", aws_lb.viewer[0].arn)[5], "loadbalancer/")
      }
    }
  }
  provider = aws.region
}
resource "aws_cloudwatch_metric_alarm" "actor_4xx_anomaly" {
  count               = !var.shared_load_balancers_enabled ? 1 : 0
  actions_enabled     = false
  alarm_description   = "Anomaly detection for 4XX errors returned to actor users in ${var.environment_name}. Check the ${aws_cloudwatch_query_definition.alarm_4xx_responses["actor"].name} saved query in CloudWatch Logs Insights."
  alarm_name          = "${var.environment_name} actor 4XX anomaly"
  datapoints_to_alarm = 2
  evaluation_periods  = 2
  threshold_metric_id = "ad1"
  comparison_operator = "GreaterThanUpperThreshold"

  insufficient_data_actions = []
  treat_missing_data        = "notBreaching"

  alarm_actions = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions    = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  metric_query {
    id          = "ad1"
    expression  = "ANOMALY_DETECTION_BAND(m1, 4)"
    label       = "4XX anomaly detection band"
    return_data = true
  }
  metric_query {
    id          = "m1"
    return_data = true
    metric {
      metric_name = "HTTPCode_Target_4XX_Count"
      namespace   = "AWS/ApplicationELB"
      period      = 60
      stat        = "Sum"
      dimensions = {
        "LoadBalancer" = trimprefix(split(":", aws_lb.use[0].arn)[5], "loadbalancer/")
      }
    }
  }
  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "unexpected_data_lpa_api_resposnes" {
  actions_enabled     = true
  alarm_name          = "${var.environment_name}_unexpected_data_lpa_api_resposnes"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  alarm_description   = "Increase in unexpected data from the LPA API. Check the ${aws_cloudwatch_query_definition.alarm_events["unexpected_lpa_api_data"].name} saved query in CloudWatch Logs Insights."
  namespace           = "${var.environment_name}_events"
  metric_name         = "${var.environment_name}_unexpected_data_lpa_api_responses"
  comparison_operator = "GreaterThanOrEqualToThreshold"
  period              = 180
  evaluation_periods  = 1
  datapoints_to_alarm = 1
  statistic           = "Sum"
  threshold           = 5
  treat_missing_data  = "notBreaching"

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "api_5xx_errors" {
  actions_enabled     = true
  alarm_name          = "${var.environment_name}_api_5xx_errors"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  alarm_description   = "API 5XX errors in ${var.environment_name}. Check the ${aws_cloudwatch_query_definition.alarm_5xx_responses["api"].name} saved query in CloudWatch Logs Insights."
  metric_name         = aws_cloudwatch_log_metric_filter.api_5xx_errors.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  period              = 60
  evaluation_periods  = 3
  datapoints_to_alarm = 2
  statistic           = "Sum"
  threshold           = 5
  namespace           = aws_cloudwatch_log_metric_filter.api_5xx_errors.metric_transformation[0].namespace
  treat_missing_data  = "notBreaching"

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "onelogin_reported_unavailable" {
  actions_enabled     = true
  alarm_name          = "${var.environment_name}_onelogin_reported_unavailable"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  alarm_description   = "GOV.UK One Login reported that the service is unavailable. Check the ${aws_cloudwatch_query_definition.alarm_events["onelogin_unavailable"].name} saved query in CloudWatch Logs Insights."
  metric_name         = "auth_onelogin_not_available_event"
  comparison_operator = "GreaterThanOrEqualToThreshold"
  period              = 60
  evaluation_periods  = 2
  datapoints_to_alarm = 2
  statistic           = "Sum"
  threshold           = 1
  namespace           = aws_cloudwatch_log_metric_filter.log_event_code_metrics["event_code.AUTH_ONELOGIN_NOT_AVAILABLE"].metric_transformation[0].namespace
  treat_missing_data  = "notBreaching"

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "actor_ddos_attack_external" {
  count               = !var.shared_load_balancers_enabled ? 1 : 0
  alarm_name          = "${var.environment_name}_ActorDDoSDetected"
  comparison_operator = "GreaterThanThreshold"
  evaluation_periods  = "3"
  metric_name         = "DDoSDetected"
  namespace           = "AWS/DDoSProtection"
  period              = "60"
  statistic           = "Average"
  threshold           = "0"
  alarm_description   = "AWS Shield Advanced detected a DDoS attack against the actor load balancer. Check AWS Shield > Overview for attack details."
  treat_missing_data  = "notBreaching"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  dimensions = {
    ResourceArn = aws_lb.use[0].arn
  }

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "viewer_ddos_attack_external" {
  count               = !var.shared_load_balancers_enabled ? 1 : 0
  alarm_name          = "${var.environment_name}_ViewerDDoSDetected"
  comparison_operator = "GreaterThanThreshold"
  evaluation_periods  = "3"
  metric_name         = "DDoSDetected"
  namespace           = "AWS/DDoSProtection"
  period              = "60"
  statistic           = "Average"
  threshold           = "0"
  alarm_description   = "AWS Shield Advanced detected a DDoS attack against the viewer load balancer. Check AWS Shield > Overview for attack details."
  treat_missing_data  = "notBreaching"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  dimensions = {
    ResourceArn = aws_lb.viewer[0].arn
  }

  provider = aws.region
}


resource "aws_cloudwatch_metric_alarm" "admin_ddos_attack_external" {
  count               = !var.shared_load_balancers_enabled ? 1 : 0
  alarm_name          = "${var.environment_name}_AdminDDoSDetected"
  comparison_operator = "GreaterThanThreshold"
  evaluation_periods  = "3"
  metric_name         = "DDoSDetected"
  namespace           = "AWS/DDoSProtection"
  period              = "60"
  statistic           = "Average"
  threshold           = "0"
  alarm_description   = "AWS Shield Advanced detected a DDoS attack against the admin load balancer. Check AWS Shield > Overview for attack details."
  treat_missing_data  = "notBreaching"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  dimensions = {
    ResourceArn = aws_lb.admin[0].arn
  }

  provider = aws.region
}

moved {
  from = aws_cloudwatch_metric_alarm.pdf_high_task_cpu
  to   = aws_cloudwatch_metric_alarm.high_task_cpu["pdf"]
}

moved {
  from = aws_cloudwatch_metric_alarm.pdf_high_task_memory
  to   = aws_cloudwatch_metric_alarm.high_task_memory["pdf"]
}

resource "aws_cloudwatch_metric_alarm" "high_task_cpu" {
  for_each            = local.ecs_services
  alarm_name          = "${var.environment_name}-${each.key}-high-task-cpu"
  comparison_operator = "GreaterThanOrEqualToThreshold"
  evaluation_periods  = 3
  threshold           = 90
  alarm_description   = "${each.key} service task has very high CPU utilisation. Check ECS > ${aws_ecs_cluster.use_an_lpa.name} > ${each.value} > Health and metrics."

  metric_query {
    id          = "max_cpu"
    return_data = true
    metric {
      metric_name = "CPUUtilization"
      namespace   = "AWS/ECS"
      period      = 60
      stat        = "Maximum"
      dimensions = {
        ServiceName = each.value
        ClusterName = aws_ecs_cluster.use_an_lpa.name
      }
    }
  }

  alarm_actions = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions    = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  provider      = aws.region
}

resource "aws_cloudwatch_metric_alarm" "high_task_memory" {
  for_each            = local.ecs_services
  alarm_name          = "${var.environment_name}-${each.key}-high-task-memory"
  comparison_operator = "GreaterThanOrEqualToThreshold"
  evaluation_periods  = 3
  threshold           = 90
  alarm_description   = "${each.key} service task has very high memory utilisation. Check ECS > ${aws_ecs_cluster.use_an_lpa.name} > ${each.value} > Health and metrics."

  metric_query {
    id          = "max_mem"
    return_data = true
    metric {
      metric_name = "MemoryUtilization"
      namespace   = "AWS/ECS"
      period      = 60
      stat        = "Maximum"
      dimensions = {
        ServiceName = each.value
        ClusterName = aws_ecs_cluster.use_an_lpa.name
      }
    }
  }

  alarm_actions = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions    = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  provider      = aws.region
}

resource "aws_cloudwatch_metric_alarm" "dynamodb_read_capacity_anomaly" {
  for_each                  = var.cloudwatch_anomaly_detection_alarms_enabled ? var.dynamodb_tables : {}
  alarm_name                = "${var.environment_name}-${each.key}-read-capacity-anomaly"
  alarm_description         = "DynamoDB read consumption anomaly on ${each.value.name}. Check DynamoDB > Tables > ${each.value.name} > Monitor."
  actions_enabled           = var.dynamodb_alarms_enabled
  comparison_operator       = "GreaterThanUpperThreshold"
  evaluation_periods        = 3
  datapoints_to_alarm       = 2
  threshold_metric_id       = "expected"
  treat_missing_data        = "notBreaching"
  insufficient_data_actions = []
  alarm_actions             = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions                = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])

  metric_query {
    id          = "reads"
    return_data = false

    metric {
      metric_name = "ConsumedReadCapacityUnits"
      namespace   = "AWS/DynamoDB"
      period      = 300
      stat        = "Sum"
      dimensions = {
        TableName = each.value.name
      }
    }
  }

  metric_query {
    id          = "checked_reads"
    expression  = "IF((HOUR(reads) == 3 AND MINUTE(reads) < 10) OR (DAY(reads) == 1 AND HOUR(reads) == 9 AND MINUTE(reads) >= 10 AND MINUTE(reads) <= 30), 0, reads)"
    label       = "DynamoDB read consumption"
    return_data = true
  }

  metric_query {
    id          = "expected"
    expression  = "ANOMALY_DETECTION_BAND(checked_reads, 4)"
    label       = "Expected DynamoDB read consumption"
    return_data = true
  }

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "cpu_usage_anomaly" {
  for_each            = var.cloudwatch_anomaly_detection_alarms_enabled ? local.ecs_services : {}
  actions_enabled     = false
  alarm_name          = "${var.environment_name}-${each.key}-cpu-usage-anomaly"
  alarm_description   = "Anomaly detection for CPU utilisation of the ${each.key} service in ${var.environment_name}"
  comparison_operator = "GreaterThanUpperThreshold"
  evaluation_periods  = 3
  datapoints_to_alarm = 3
  threshold_metric_id = "ad1"
  treat_missing_data  = "notBreaching"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions          = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])

  metric_query {
    id          = "ad1"
    expression  = "ANOMALY_DETECTION_BAND(m1, 2)"
    label       = "CPU utilisation anomaly detection band"
    return_data = true
  }
  metric_query {
    id          = "m1"
    return_data = true
    metric {
      metric_name = "CPUUtilization"
      namespace   = "AWS/ECS"
      period      = 60
      stat        = "Average"
      dimensions = {
        ServiceName = each.value
        ClusterName = aws_ecs_cluster.use_an_lpa.name
      }
    }
  }

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "memory_usage_anomaly" {
  for_each            = var.cloudwatch_anomaly_detection_alarms_enabled ? local.ecs_services : {}
  actions_enabled     = false
  alarm_name          = "${var.environment_name}-${each.key}-memory-usage-anomaly"
  alarm_description   = "Anomaly detection for memory utilisation of the ${each.key} service in ${var.environment_name}"
  comparison_operator = "GreaterThanUpperThreshold"
  evaluation_periods  = 3
  datapoints_to_alarm = 3
  threshold_metric_id = "ad1"
  treat_missing_data  = "notBreaching"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions          = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])

  metric_query {
    id          = "ad1"
    expression  = "ANOMALY_DETECTION_BAND(m1, 2)"
    label       = "Memory utilisation anomaly detection band"
    return_data = true
  }
  metric_query {
    id          = "m1"
    return_data = true
    metric {
      metric_name = "MemoryUtilization"
      namespace   = "AWS/ECS"
      period      = 60
      stat        = "Average"
      dimensions = {
        ServiceName = each.value
        ClusterName = aws_ecs_cluster.use_an_lpa.name
      }
    }
  }

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "download_summary_anomaly" {
  count               = var.cloudwatch_anomaly_detection_alarms_enabled ? 1 : 0
  actions_enabled     = true
  alarm_description   = "Anomaly detection for LPA summary downloads. Check the ${aws_cloudwatch_query_definition.alarm_events["download_summary"].name} saved query in CloudWatch Logs Insights."
  alarm_name          = "${var.environment_name}-download-summary-anomaly"
  datapoints_to_alarm = 2
  evaluation_periods  = 3
  threshold_metric_id = "ad1"
  comparison_operator = "GreaterThanUpperThreshold"

  insufficient_data_actions = []
  treat_missing_data        = "notBreaching"

  alarm_actions = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions    = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  metric_query {
    id          = "ad1"
    expression  = "ANOMALY_DETECTION_BAND(m1, 4)"
    label       = "Download summary anomaly detection band"
    return_data = true
  }
  metric_query {
    id          = "m1"
    return_data = true
    metric {
      metric_name = "download_summary_event"
      namespace   = "${var.environment_name}_events"
      period      = 300
      stat        = "Sum"
    }
  }
  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "account_deleted" {
  actions_enabled     = true
  alarm_name          = "${var.environment_name}_account_deleted"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  alarm_description   = "High number of accounts deleted. Check the ${aws_cloudwatch_query_definition.alarm_events["account_deleted"].name} saved query in CloudWatch Logs Insights."
  metric_name         = "account_deleted_event"
  comparison_operator = "GreaterThanOrEqualToThreshold"
  period              = 300
  evaluation_periods  = 1
  datapoints_to_alarm = 1
  statistic           = "Sum"
  threshold           = 5
  namespace           = "${var.environment_name}_events"
  treat_missing_data  = "notBreaching"

  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "viewer_share_code_not_found_anomaly" {
  count               = var.cloudwatch_anomaly_detection_alarms_enabled ? 1 : 0
  actions_enabled     = true
  alarm_description   = "Anomaly detection for share codes not found by viewer users. Check the ${aws_cloudwatch_query_definition.alarm_events["share_code_not_found"].name} saved query in CloudWatch Logs Insights."
  alarm_name          = "${var.environment_name}-viewer-share-code-not-found-anomaly"
  datapoints_to_alarm = 2
  evaluation_periods  = 3
  threshold_metric_id = "ad1"
  comparison_operator = "GreaterThanUpperThreshold"

  insufficient_data_actions = []
  treat_missing_data        = "notBreaching"

  alarm_actions = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  ok_actions    = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  metric_query {
    id          = "ad1"
    expression  = "ANOMALY_DETECTION_BAND(m1, 4)"
    label       = "Share code not found anomaly detection band"
    return_data = true
  }
  metric_query {
    id          = "m1"
    return_data = true
    metric {
      metric_name = "view_lpa_share_code_not_found_event"
      namespace   = "${var.environment_name}_events"
      period      = 300
      stat        = "Sum"
    }
  }
  provider = aws.region
}

resource "aws_cloudwatch_metric_alarm" "viewer_code_failure_rate_limit" {
  actions_enabled     = true
  alarm_name          = "${var.environment_name}_viewer_code_failure_rate_limit"
  alarm_actions       = compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn])
  alarm_description   = "Viewer users rate limited after repeated failed share code attempts. Check the ${aws_cloudwatch_query_definition.alarm_viewer_rate_limit.name} saved query in CloudWatch Logs Insights."
  metric_name         = "viewer_code_failure_rate_limit_event"
  comparison_operator = "GreaterThanOrEqualToThreshold"
  period              = 300
  evaluation_periods  = 3
  datapoints_to_alarm = 2
  statistic           = "Sum"
  threshold           = 4
  namespace           = "${var.environment_name}_events"
  treat_missing_data  = "notBreaching"

  provider = aws.region
}

locals {
  ecs_services = {
    actor     = aws_ecs_service.use.name
    viewer    = aws_ecs_service.viewer.name
    admin     = aws_ecs_service.admin.name
    api       = aws_ecs_service.api.name
    pdf       = aws_ecs_service.pdf.name
    gotenberg = aws_ecs_service.gotenberg.name
  }
}
