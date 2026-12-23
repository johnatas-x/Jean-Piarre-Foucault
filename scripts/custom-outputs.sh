#!/bin/sh

# Custom outputs, sourced by the DDEV commands: no shell option set here (each
# command sets its own).

# Colors.
RED='\033[0;31m'
GREEN='\033[0;32m'
GREEN_BG='\033[1;30;0;42m'
LAVENDER_BG='\033[1;30;0;44m'
YELLOW='\033[1;33m'
NC='\033[0m'

# Yellow boxed output.
yellow_boxed() {
  padding=2
  text_length=${#1}
  box_width=$((text_length + padding * 2))
  horizontal_line="$(printf '%*s' "$box_width" '' | tr ' ' '-')"
  left_padding=$(( (box_width - text_length) / 2 ))
  right_padding=$(( box_width - left_padding - text_length ))

  printf "${YELLOW}+%s+${NC}\n" "$horizontal_line"
  printf "${YELLOW}|%*s|${NC}\n" "$box_width" ""
  printf "${YELLOW}|%*s${NC}" "$left_padding" ""
  printf "%b" "${YELLOW}${1}${NC}"
  printf "${YELLOW}%*s|${NC}\n" "$right_padding" ""
  printf "${YELLOW}|%*s|${NC}\n" "$box_width" ""
  printf "${YELLOW}+%s+${NC}\n" "$horizontal_line"
}

# Red output.
echo_red() {
  printf "%b\n" "${RED}${1}${NC}"
}

# Yellow output.
echo_yellow() {
  printf "%b\n" "${YELLOW}${1}${NC}"
}

# Green output.
echo_green() {
  printf "%b\n" "${GREEN}${1}${NC}"
}

# Green background output.
echo_green_bg() {
  printf "%b\n" "${GREEN_BG}${1}${NC}"
}

# Lavender background output.
echo_lavender_bg() {
  printf "%b\n" "${LAVENDER_BG}${1}${NC}"
}
