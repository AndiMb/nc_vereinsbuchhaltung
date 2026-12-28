/** Ein Mitglied des Vereins, auch ein ausgetretenes – kein externer Spender und keine anonymisierte Akte. */
export function isRegularMember(member) {
	return !member.donorOnly && !member.redactedAt
}

/** Ein Mitglied von heute: ohne Ausgetretene. */
export function isCurrentMember(member) {
	return member.active && isRegularMember(member)
}
