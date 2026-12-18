/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Classes/Class.java to edit this template
 */
package app.espai.search;

import app.espai.events.ItemChangedEvent;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.enterprise.event.Observes;
import jakarta.enterprise.event.TransactionPhase;
import jakarta.inject.Inject;
import java.util.logging.Level;
import java.util.logging.Logger;

/**
 *
 * @author rborowski
 */
@ApplicationScoped
public class ItemChangedEventRelay {
  
  @Inject
  private jakarta.enterprise.event.Event<ItemChangedEvent> itemChanged;

  public void afterCommit(@Observes(during = TransactionPhase.AFTER_SUCCESS) ItemChangedEvent e) {
    itemChanged.fireAsync(e).exceptionally(ex -> {
      Logger.getLogger(ItemChangedEventRelay.class.getName()).log(
              Level.SEVERE, "Async ItemChangedEvent failed", ex);
      return null;
    });
  }
  
}
