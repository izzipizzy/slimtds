// Offer Studio sets run in auto mode: repeat shows keep the design and artwork, only offer texts change.
import assert from 'node:assert/strict'
import {chooseCombination} from '../../resources/js/plugins/rotation.js'

const set = {mode: 'auto', layouts: ['split', 'sticky', 'choice'], offers: ['a', 'b', 'c', 'd', 'e'], art: ['x', 'y', 'z'], count: 2, backdrop: {opacity: 70, blur: 10}}
const seeded = seed => () => (seed = (seed * 16807) % 2147483647) / 2147483647

const first = chooseCombination(set, [], seeded(7))
assert.equal(first.id, [first.layout, ...first.offerIds, ...first.artIds].join(':'))
assert.deepEqual(first.backdrop, {enabled: true, opacity: 70, blur: 10, blockClicks: true}, 'set backdrop overrides defaults')

const history = [first.id]
for (let i = 0; i < 20; i++) {
  const next = chooseCombination(set, history, seeded(100 + i))
  assert.equal(next.layout, first.layout, 'design is kept within a visit')
  assert.deepEqual(next.artIds, first.artIds, 'artwork is kept within a visit')
  assert.ok(next.offerIds.every(id => set.offers.includes(id)))
}

// A design removed from the set since the last show is not reused.
const changed = chooseCombination({...set, layouts: ['choice']}, [['split', 'a', 'b', 'x', 'y'].join(':')], seeded(3))
assert.equal(changed.layout, 'choice')

// History from a set with a different card count does not leak artwork across.
const other = chooseCombination({...set, count: 3}, [['split', 'a', 'b', 'x', 'y'].join(':')], seeded(5))
assert.equal(other.artIds.length, 3)

// lockedArt still wins over kept artwork; sets without backdrop keep the old defaults.
const locked = chooseCombination({...set, offers: ['a', 'b'], lockedArt: {a: 'z'}, backdrop: undefined}, [['split', 'b', 'a', 'x', 'y'].join(':')], seeded(9))
assert.equal(locked.artIds[locked.offerIds.indexOf('a')], 'z')
assert.deepEqual(locked.backdrop, {enabled: true, opacity: 55, blur: 6, blockClicks: true})

console.log('rotation-studio: ok')
