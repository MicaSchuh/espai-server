/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.dao;

import app.espai.events.HallCapacityChangedEvent;
import app.espai.model.HallCapacity;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.enterprise.event.Event;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.transaction.Transactional;

/**
 * DAO class for hallCapacity
 */
@Named
@ApplicationScoped
public class HallCapacities extends AbstractHallCapacities {
  
  @Inject
  private Event<HallCapacityChangedEvent> hallCapacityChangedEvent;

  @Override
  @Transactional
  public HallCapacity save(HallCapacity hallCapacity) {
    hallCapacity = super.save(hallCapacity);
    hallCapacityChangedEvent.fire(new HallCapacityChangedEvent(hallCapacity));
    return hallCapacity;
  }

  @Transactional
  public void delete(HallCapacity hallCapacity) {
    super.delete(hallCapacity);
    hallCapacityChangedEvent.fire(new HallCapacityChangedEvent(hallCapacity));
  }

}